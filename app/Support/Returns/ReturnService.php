<?php

namespace App\Support\Returns;

use App\Enums\LocationKind;
use App\Enums\ReturnDisposition;
use App\Enums\ReturnStatus;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\DocumentSequence;
use App\Models\StockReturn;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private StockPoster $poster,
        private ApprovalWorkflow $workflow,
    ) {}

    /**
     * Receive returned goods onto the dock, in quarantine.
     *
     * @param  array{store_id: int, stock_request_id?: int|null, notes?: string|null, lines: list<array{sku_id: int, quantity: numeric-string, condition_note?: string|null}>}  $data
     */
    public function receive(Warehouse $warehouse, User $user, array $data): StockReturn
    {
        return DB::transaction(function () use ($warehouse, $user, $data): StockReturn {
            $return = StockReturn::create([
                ...collect($data)->except('lines')->all(),
                'warehouse_id' => $warehouse->id,
                'return_no' => DocumentSequence::next('return'),
                'status' => ReturnStatus::AwaitingDisposition,
                'received_by' => $user->id,
                'received_at' => now(),
            ]);
            $return->lines()->createMany($data['lines']);

            $dock = $warehouse->locationOfKind(LocationKind::Dock);
            $source = $warehouse->locationOfKind(LocationKind::Dispatched);
            $lines = [];
            foreach ($return->lines as $line) {
                $in = new LedgerLine($dock, $line->sku_id, Qty::of($line->quantity), StockStatus::Quarantine, $line->lot_id);
                $lines[] = $in;
                $lines[] = $in->opposite($source);
            }
            $this->poster->post(StockTransactionType::Return, $warehouse, $lines, "return-{$return->id}", $return);

            return $return;
        });
    }

    /**
     * Propose what happens to each line and send it for approval.
     *
     * @param  array<int, string>  $dispositions  keyed by line id
     *
     * @throws ValidationException
     */
    public function propose(StockReturn $return, User $user, array $dispositions): StockReturn
    {
        if ($return->status !== ReturnStatus::AwaitingDisposition) {
            throw ValidationException::withMessages(['return' => "This return is {$return->status->label()}."]);
        }

        return DB::transaction(function () use ($return, $user, $dispositions): StockReturn {
            foreach ($return->lines as $line) {
                $line->update(['disposition' => $dispositions[$line->id] ?? throw ValidationException::withMessages(['lines' => 'Choose what happens to every line.'])]);
            }
            $return->update(['status' => ReturnStatus::PendingApproval]);
            $this->workflow->submit($return->load('lines'), $user);

            return $return->fresh();
        });
    }

    /**
     * Carry out the approved dispositions.
     */
    public function complete(StockReturn $return): StockReturn
    {
        $return->loadMissing(['lines', 'warehouse']);
        $dock = $return->warehouse->locationOfKind(LocationKind::Dock);
        $adjustment = $return->warehouse->locationOfKind(LocationKind::Adjustment);
        $lines = [];

        foreach ($return->lines as $line) {
            $quantity = Qty::of($line->quantity);
            $out = new LedgerLine($dock, $line->sku_id, Qty::negate($quantity), StockStatus::Quarantine, $line->lot_id);
            $lines[] = $out;
            $lines[] = match ($line->disposition) {
                ReturnDisposition::Restock => new LedgerLine($dock, $line->sku_id, $quantity, StockStatus::Available, $line->lot_id),
                ReturnDisposition::Damaged => new LedgerLine($dock, $line->sku_id, $quantity, StockStatus::Damaged, $line->lot_id),
                ReturnDisposition::WriteOff => new LedgerLine($adjustment, $line->sku_id, $quantity, StockStatus::Quarantine, $line->lot_id),
            };
        }

        $this->poster->post(StockTransactionType::StatusChange, $return->warehouse, $lines, "return-disposition-{$return->id}", $return, "Return {$return->return_no} disposition");
        $return->forceFill(['status' => ReturnStatus::Completed, 'completed_at' => now()])->save();

        return $return;
    }
}
