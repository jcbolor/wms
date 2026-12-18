<?php

namespace App\Support\Stock;

use App\Enums\StockTransactionType;
use App\Events\StockPosted;
use App\Exceptions\StockException;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\StockTransaction;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The only way stock changes. Posts a balanced transaction to the append-only ledger
 * and updates the cached balances in the same database transaction.
 *
 * See docs/stock-ledger-design.md.
 */
class StockPoster
{
    /**
     * @param  list<LedgerLine>  $lines
     *
     * @throws StockException
     */
    public function post(
        StockTransactionType $type,
        Warehouse $warehouse,
        array $lines,
        string $idempotencyKey,
        ?Model $reference = null,
        ?string $note = null,
        ?int $reversesId = null,
    ): StockTransaction {
        // A retried scan: hand back what was posted the first time.
        if ($existing = StockTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $existing;
        }

        $this->assertValid($warehouse, $lines);

        try {
            return DB::transaction(function () use ($type, $warehouse, $lines, $idempotencyKey, $reference, $note, $reversesId): StockTransaction {
                $balances = $this->lockBalances($warehouse, $lines);
                $postedAt = now();

                $transaction = StockTransaction::create([
                    'warehouse_id' => $warehouse->id,
                    'type' => $type,
                    'reference_type' => $reference?->getMorphClass(),
                    'reference_id' => $reference?->getKey(),
                    'reverses_id' => $reversesId,
                    'idempotency_key' => $idempotencyKey,
                    'posted_by' => Auth::id(),
                    'posted_at' => $postedAt,
                    'note' => $note,
                ]);

                foreach ($lines as $line) {
                    $transaction->entries()->create([
                        'location_id' => $line->location->id,
                        'sku_id' => $line->skuId,
                        'lot_id' => $line->lotId,
                        'stock_status' => $line->status,
                        'quantity' => $line->quantity,
                        'entered_uom_id' => $line->enteredUomId,
                        'entered_quantity' => $line->enteredQuantity,
                        'unit_cost' => $line->unitCost,
                        'posted_at' => $postedAt,
                    ]);

                    $this->apply($balances[$line->balanceKey()], $line);
                }

                StockPosted::dispatch($transaction);

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Two devices sent the same confirmation at once; the other one won.
            return StockTransaction::query()->where('idempotency_key', $idempotencyKey)->first() ?? throw $exception;
        }
    }

    /**
     * Undo a transaction by posting every line again with the sign flipped.
     *
     * @throws StockException
     */
    public function reverse(StockTransaction $transaction, string $idempotencyKey, ?string $note = null): StockTransaction
    {
        if ($transaction->reversal()->exists()) {
            throw new StockException('This transaction has already been reversed.');
        }

        $lines = $transaction->entries()->with('location')->get()->map(fn ($entry) => new LedgerLine(
            $entry->location,
            $entry->sku_id,
            Qty::negate($entry->quantity),
            $entry->stock_status,
            $entry->lot_id,
        ))->all();

        return $this->post(StockTransactionType::Reversal, $transaction->warehouse, $lines, $idempotencyKey, $transaction, $note, $transaction->id);
    }

    /**
     * @param  list<LedgerLine>  $lines
     *
     * @throws StockException
     */
    private function assertValid(Warehouse $warehouse, array $lines): void
    {
        if ($lines === []) {
            throw new StockException('Nothing to post.');
        }

        $skus = Sku::query()->whereIn('id', collect($lines)->pluck('skuId'))->get()->keyBy('id');

        foreach ($lines as $line) {
            if ($line->location->warehouse_id !== $warehouse->id) {
                throw new StockException("Location {$line->location->code} is in another warehouse.");
            }

            if (bccomp($line->quantity, '0', 4) === 0) {
                throw new StockException('A line cannot move zero units.');
            }

            $sku = $skus[$line->skuId] ?? throw new StockException('Unknown SKU.');
            if ($sku->track_lot && $line->lotId === null && ! $line->location->isVirtual()) {
                throw new StockException("{$sku->code} is tracked by lot: choose the lot.");
            }
        }

        // Every transaction balances: stock only moves, it never appears or disappears.
        $unbalanced = collect($lines)
            ->groupBy(fn (LedgerLine $line) => $line->skuId.':'.($line->lotId ?? 0))
            ->first(fn (Collection $group) => bccomp($group->reduce(fn (string $sum, LedgerLine $line) => bcadd($sum, $line->quantity, 4), '0'), '0', 4) !== 0);

        if ($unbalanced) {
            throw new StockException('The lines of a stock transaction must add up to zero for each SKU and lot.');
        }
    }

    /**
     * Make sure a balance row exists for every line, then lock them all in one fixed order,
     * so two people moving overlapping stock wait for each other instead of deadlocking.
     *
     * @param  list<LedgerLine>  $lines
     * @return array<string, StockBalance>
     */
    private function lockBalances(Warehouse $warehouse, array $lines): array
    {
        $keys = collect($lines)->unique(fn (LedgerLine $line) => $line->balanceKey())->sortBy(fn (LedgerLine $line) => $line->balanceKey())->values();

        // Create missing rows and lock existing ones in one statement. "Insert or ignore" would
        // take a shared lock on an existing row that is then upgraded below, and two posters
        // upgrading the same row deadlock; an upsert takes the exclusive lock straight away.
        DB::table((new StockBalance)->getTable())->upsert($keys->map(fn (LedgerLine $line) => [
            'customer_id' => $warehouse->customer_id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $line->location->id,
            'sku_id' => $line->skuId,
            'lot_id' => $line->lotId ?? 0,
            'stock_status' => $line->status->value,
            'quantity' => 0,
            'is_virtual' => $line->location->isVirtual(),
            'version' => 0,
            'updated_at' => now(),
        ])->all(), ['location_id', 'sku_id', 'lot_id', 'stock_status'], ['version' => DB::raw('version')]);

        return $keys->mapWithKeys(fn (LedgerLine $line) => [
            $line->balanceKey() => StockBalance::query()
                ->where('location_id', $line->location->id)
                ->where('sku_id', $line->skuId)
                ->where('lot_id', $line->lotId ?? 0)
                ->where('stock_status', $line->status)
                ->lockForUpdate()
                ->firstOrFail(),
        ])->all();
    }

    /**
     * @throws StockException
     */
    private function apply(StockBalance $balance, LedgerLine $line): void
    {
        $before = (string) $balance->quantity;
        $after = bcadd($before, $line->quantity, 4);

        if (! $line->location->isVirtual() && bccomp($after, '0', 4) < 0) {
            $sku = Sku::query()->find($line->skuId);
            throw new StockException(sprintf('Not enough %s stock of %s in %s: %s on hand.', strtolower($line->status->label()), $sku?->code, $line->location->code, Qty::format($before)));
        }

        $balance->forceFill([
            'quantity' => $after,
            'version' => $balance->version + 1,
            // When a location goes from empty to stocked, remember when, for oldest-first picking.
            'stocked_at' => bccomp($before, '0', 4) <= 0 && bccomp($after, '0', 4) > 0 ? now() : $balance->stocked_at,
        ])->save();
    }
}
