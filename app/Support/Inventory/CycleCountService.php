<?php

namespace App\Support\Inventory;

use App\Enums\CycleCountStatus;
use App\Enums\LocationKind;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\CycleCount;
use App\Models\CycleCountLine;
use App\Models\DocumentSequence;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Blind cycle counts: count, recount the differences, approve, post the corrections.
 * Only available stock is counted; quarantined or damaged stock is handled by adjustments.
 */
class CycleCountService
{
    public function __construct(
        private StockPoster $poster,
        private ApprovalWorkflow $workflow,
    ) {}

    /**
     * Start a count of the given bins, with a line for every SKU and lot currently in them.
     *
     * @param  list<int>  $locationIds
     */
    public function create(Warehouse $warehouse, array $locationIds, User $user, ?string $note = null): CycleCount
    {
        return DB::transaction(function () use ($warehouse, $locationIds, $user, $note): CycleCount {
            $count = CycleCount::create([
                'warehouse_id' => $warehouse->id,
                'count_no' => DocumentSequence::next('count'),
                'status' => CycleCountStatus::Open,
                'created_by' => $user->id,
                'note' => $note,
            ]);

            $balances = StockBalance::query()
                ->whereIn('location_id', $locationIds)
                ->where('stock_status', StockStatus::Available)
                ->where('quantity', '>', 0)
                ->get();

            foreach ($balances as $balance) {
                $count->lines()->create(['location_id' => $balance->location_id, 'sku_id' => $balance->sku_id, 'lot_id' => $balance->lot_id ?: null]);
            }

            return $count;
        });
    }

    /**
     * Add a line for stock found in a counted bin that the system did not expect.
     *
     * @throws ValidationException
     */
    public function addFound(CycleCount $count, int $locationId, int $skuId, ?int $lotId): CycleCountLine
    {
        if (! in_array($count->status, [CycleCountStatus::Open, CycleCountStatus::Recount], true)) {
            throw ValidationException::withMessages(['count' => 'Lines can only be added while counting.']);
        }

        return $count->lines()->firstOrCreate(['location_id' => $locationId, 'sku_id' => $skuId, 'lot_id' => $lotId]);
    }

    /**
     * The first count. Snapshots the system quantities, then sends differences to recount.
     *
     * @param  array<int, numeric-string>  $quantities  keyed by line id
     *
     * @throws ValidationException
     */
    public function submitCount(CycleCount $count, User $user, array $quantities): CycleCount
    {
        $this->assertStatus($count, CycleCountStatus::Open);

        return DB::transaction(function () use ($count, $user, $quantities): CycleCount {
            foreach ($count->lines as $line) {
                $line->update([
                    'counted_quantity' => $quantities[$line->id] ?? throw ValidationException::withMessages(['lines' => 'Count every line, entering 0 for an empty bin.']),
                    'system_quantity' => $this->systemQuantity($line),
                ]);
            }

            $count->forceFill(['counted_by' => $user->id, 'counted_at' => now()])->save();
            $count->load('lines');

            if (! $this->hasVariance($count)) {
                return $this->post($count);
            }

            $count->forceFill(['status' => CycleCountStatus::Recount])->save();

            return $count;
        });
    }

    /**
     * The recount of differing lines, by someone other than the first counter.
     *
     * @param  array<int, numeric-string>  $quantities  keyed by line id; only lines with a variance
     *
     * @throws ValidationException
     */
    public function submitRecount(CycleCount $count, User $user, array $quantities): CycleCount
    {
        $this->assertStatus($count, CycleCountStatus::Recount);

        if ($count->counted_by === $user->id) {
            throw ValidationException::withMessages(['count' => 'The recount must be done by someone other than the first counter.']);
        }

        return DB::transaction(function () use ($count, $user, $quantities): CycleCount {
            foreach ($count->lines as $line) {
                if (bccomp($line->variance(), '0', 4) !== 0 || $line->recount_quantity !== null) {
                    $line->update(['recount_quantity' => $quantities[$line->id] ?? throw ValidationException::withMessages(['lines' => 'Recount every highlighted line.'])]);
                }
            }

            $count->forceFill(['recounted_by' => $user->id, 'recounted_at' => now()])->save();
            $count->load('lines');

            if (! $this->hasVariance($count)) {
                return $this->post($count);
            }

            $count->forceFill(['status' => CycleCountStatus::PendingApproval])->save();
            $this->workflow->submit($count, $user);

            return $count->fresh();
        });
    }

    /**
     * Post every difference as a count adjustment against the Adjustment location.
     */
    public function post(CycleCount $count): CycleCount
    {
        $count->loadMissing(['lines.location', 'warehouse']);
        $adjustment = $count->warehouse->locationOfKind(LocationKind::Adjustment);
        $lines = [];

        foreach ($count->lines as $line) {
            $variance = $line->variance();
            if (bccomp($variance, '0', 4) === 0) {
                continue;
            }

            $change = new LedgerLine($line->location, $line->sku_id, $variance, StockStatus::Available, $line->lot_id);
            $lines[] = $change;
            $lines[] = $change->opposite($adjustment);
        }

        if ($lines !== []) {
            $this->poster->post(StockTransactionType::CountAdjustment, $count->warehouse, $lines, "count-{$count->id}", $count, "Cycle count {$count->count_no}");
        }

        $count->forceFill(['status' => CycleCountStatus::Posted, 'posted_at' => now()])->save();

        return $count;
    }

    /**
     * A rejected variance: clear the recount so the differing lines are counted again.
     */
    public function reopenForRecount(CycleCount $count): CycleCount
    {
        $count->lines()->update(['recount_quantity' => null]);
        $count->forceFill(['status' => CycleCountStatus::Recount, 'recounted_by' => null, 'recounted_at' => null])->save();

        return $count;
    }

    public function hasVariance(CycleCount $count): bool
    {
        return $count->lines->contains(fn (CycleCountLine $line) => bccomp($line->variance(), '0', 4) !== 0);
    }

    /**
     * @return numeric-string
     */
    private function systemQuantity(CycleCountLine $line): string
    {
        return Qty::of(StockBalance::query()
            ->where('location_id', $line->location_id)
            ->where('sku_id', $line->sku_id)
            ->where('lot_id', $line->lot_id ?? 0)
            ->where('stock_status', StockStatus::Available)
            ->value('quantity'));
    }

    /**
     * @throws ValidationException
     */
    private function assertStatus(CycleCount $count, CycleCountStatus $expected): void
    {
        if ($count->status !== $expected) {
            throw ValidationException::withMessages(['count' => "This count is {$count->status->label()}."]);
        }
    }
}
