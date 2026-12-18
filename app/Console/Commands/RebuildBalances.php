<?php

namespace App\Console\Commands;

use App\Enums\LocationKind;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('warepro:rebuild-balances')]
#[Description('Recalculate every cached stock balance from the ledger')]
class RebuildBalances extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $fixed = 0;

        DB::transaction(function () use (&$fixed): void {
            $totals = DB::table('stock_ledger_entries as entries')
                ->join('locations', 'locations.id', '=', 'entries.location_id')
                ->select('entries.customer_id', 'locations.warehouse_id', 'entries.location_id', 'entries.sku_id', DB::raw('COALESCE(entries.lot_id, 0) as lot_id'), 'entries.stock_status', 'locations.kind', DB::raw('SUM(entries.quantity) as total'))
                ->groupBy('entries.customer_id', 'locations.warehouse_id', 'entries.location_id', 'entries.sku_id', DB::raw('COALESCE(entries.lot_id, 0)'), 'entries.stock_status', 'locations.kind')
                ->lockForUpdate()
                ->get();

            DB::table('stock_balances')->update(['quantity' => 0]);

            // Written 1,000 rows per statement; one statement per balance takes minutes on a large ledger.
            $now = now();
            foreach ($totals->chunk(1000) as $chunk) {
                DB::table('stock_balances')->upsert(
                    $chunk->map(fn ($row) => [
                        'customer_id' => $row->customer_id,
                        'warehouse_id' => $row->warehouse_id,
                        'location_id' => $row->location_id,
                        'sku_id' => $row->sku_id,
                        'lot_id' => $row->lot_id,
                        'stock_status' => $row->stock_status,
                        'quantity' => $row->total,
                        'is_virtual' => LocationKind::from($row->kind)->isVirtual(),
                        'updated_at' => $now,
                    ])->values()->all(),
                    ['location_id', 'sku_id', 'lot_id', 'stock_status'],
                    ['customer_id', 'warehouse_id', 'quantity', 'is_virtual', 'updated_at'],
                );
                $fixed += $chunk->count();
            }
        });

        $this->components->info("Balances rebuilt from the ledger ({$fixed} rows written).");

        return self::SUCCESS;
    }
}
