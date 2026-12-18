<?php

namespace App\Support\Receiving;

use App\Enums\LocationKind;
use App\Enums\ReceiptStatus;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\User;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receiving: count, independent check, discrepancy approval, then posting to stock.
 */
class ReceivingService
{
    public function __construct(
        private StockPoster $poster,
        private ApprovalWorkflow $workflow,
    ) {}

    /**
     * The receiver's count (and, when no independent check is required, the QC result).
     *
     * @param  array<int, array{received_quantity: numeric-string, rejected_quantity?: numeric-string|null, reject_reason?: string|null}>  $counts  keyed by line id
     *
     * @throws ValidationException
     */
    public function recordCount(Receipt $receipt, User $user, array $counts): Receipt
    {
        $this->assertStatus($receipt, ReceiptStatus::Draft);

        return DB::transaction(function () use ($receipt, $user, $counts): Receipt {
            $this->fillLines($receipt, $counts, ['received_quantity', ...($this->checkRequired($receipt) ? [] : ['rejected_quantity', 'reject_reason'])]);
            $receipt->forceFill(['status' => ReceiptStatus::Counted, 'received_by' => $user->id, 'received_at' => now()])->save();

            return $this->checkRequired($receipt) ? $receipt : $this->finish($receipt, $user);
        });
    }

    /**
     * The independent recount by a second person, with the QC result.
     *
     * @param  array<int, array{checked_quantity: numeric-string, rejected_quantity?: numeric-string|null, reject_reason?: string|null}>  $counts
     *
     * @throws ValidationException
     */
    public function recordCheck(Receipt $receipt, User $user, array $counts): Receipt
    {
        $this->assertStatus($receipt, ReceiptStatus::Counted);

        if ($receipt->received_by === $user->id) {
            throw ValidationException::withMessages(['receipt' => 'The independent check must be done by someone other than the receiver.']);
        }

        return DB::transaction(function () use ($receipt, $user, $counts): Receipt {
            $this->fillLines($receipt, $counts, ['checked_quantity', 'rejected_quantity', 'reject_reason']);
            $receipt->forceFill(['checked_by' => $user->id, 'checked_at' => now()])->save();

            return $this->finish($receipt, $user);
        });
    }

    /**
     * Post the receipt: accepted stock to the dock as available, rejects to the dock in quarantine.
     */
    public function complete(Receipt $receipt): Receipt
    {
        $receipt->loadMissing('lines.sku', 'warehouse');
        $warehouse = $receipt->warehouse;
        $dock = $warehouse->locationOfKind(LocationKind::Dock);
        $supplier = $warehouse->locationOfKind(LocationKind::Supplier);
        $lines = [];

        foreach ($receipt->lines as $line) {
            $lot = $line->lot_no
                ? Lot::query()->firstOrCreate(['sku_id' => $line->sku_id, 'lot_no' => $line->lot_no], ['expiry_date' => $line->expiry_date])
                : null;
            $baseCost = $line->unit_cost !== null ? bcdiv((string) $line->unit_cost, (string) $line->factor, 4) : null;

            foreach ([[$line->acceptedQuantity(), StockStatus::Available], [Qty::of($line->rejected_quantity), StockStatus::Quarantine]] as [$quantity, $status]) {
                if (bccomp($quantity, '0', 4) <= 0) {
                    continue;
                }

                $in = new LedgerLine($dock, $line->sku_id, $line->toBase($quantity), $status, $lot?->id, $baseCost, $line->uom_id, $quantity);
                $lines[] = $in;
                $lines[] = $in->opposite($supplier);
            }
        }

        if ($lines !== []) {
            $this->poster->post(StockTransactionType::Receipt, $warehouse, $lines, "receipt-{$receipt->id}", $receipt);
        }

        $receipt->forceFill(['status' => ReceiptStatus::Completed, 'completed_at' => now()])->save();

        return $receipt;
    }

    /**
     * A rejected discrepancy: clear the counts so the delivery is counted again.
     */
    public function reopenForRecount(Receipt $receipt): Receipt
    {
        $receipt->lines()->update(['received_quantity' => null, 'checked_quantity' => null, 'rejected_quantity' => null, 'reject_reason' => null]);
        $receipt->forceFill(['status' => ReceiptStatus::Draft, 'received_by' => null, 'received_at' => null, 'checked_by' => null, 'checked_at' => null])->save();

        return $receipt;
    }

    /**
     * Complete straight away, or send the discrepancy for approval.
     */
    private function finish(Receipt $receipt, User $user): Receipt
    {
        $receipt->load('lines');

        if (! $this->hasDiscrepancy($receipt)) {
            return $this->complete($receipt);
        }

        $receipt->forceFill(['status' => ReceiptStatus::Discrepancy])->save();
        $this->workflow->submit($receipt, $user);

        return $receipt->fresh();
    }

    public function hasDiscrepancy(Receipt $receipt): bool
    {
        $tolerance = (string) Customer::query()->findOrFail($receipt->customer_id)->setting('over_receipt_tolerance_percent');

        return $receipt->lines->contains(function (ReceiptLine $line) use ($tolerance): bool {
            $final = $line->finalQuantity();
            $countsDiffer = $line->checked_quantity !== null && bccomp(Qty::of($line->checked_quantity), Qty::of($line->received_quantity), 4) !== 0;
            $allowed = $line->expected_quantity !== null
                ? bcadd(Qty::of($line->expected_quantity), bcdiv(bcmul(Qty::of($line->expected_quantity), $tolerance, 4), '100', 4), 4)
                : null;
            $overReceived = $allowed !== null && bccomp($final, $allowed, 4) > 0;
            $rejected = bccomp(Qty::of($line->rejected_quantity), '0', 4) > 0;

            return $countsDiffer || $overReceived || $rejected;
        });
    }

    private function checkRequired(Receipt $receipt): bool
    {
        return (bool) Customer::query()->findOrFail($receipt->customer_id)->setting('require_receiving_check');
    }

    /**
     * @param  array<int, array<string, mixed>>  $counts
     * @param  list<string>  $fields
     *
     * @throws ValidationException
     */
    private function fillLines(Receipt $receipt, array $counts, array $fields): void
    {
        foreach ($receipt->lines as $line) {
            $count = $counts[$line->id] ?? throw ValidationException::withMessages(['lines' => 'Count every line before submitting.']);
            $line->fill(array_intersect_key($count, array_flip($fields)));

            $quantityField = in_array('checked_quantity', $fields, true) ? 'checked_quantity' : 'received_quantity';
            if (bccomp(Qty::of($line->rejected_quantity), Qty::of($line->{$quantityField}), 4) > 0) {
                throw ValidationException::withMessages(["lines.{$line->id}.rejected_quantity" => 'More rejected than counted.']);
            }

            $line->save();
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertStatus(Receipt $receipt, ReceiptStatus $expected): void
    {
        if ($receipt->status !== $expected) {
            throw ValidationException::withMessages(['receipt' => "This receipt is {$receipt->status->label()}, so it can't be counted now."]);
        }
    }
}
