<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('warepro:verify-ledger')]
#[Description('Check that every stock transaction balances and that cached balances match the ledger')]
class VerifyLedger extends Command
{
    /**
     * Execute the console command.
     *
     * Reads the tables directly, across all customers: this is an integrity check, not a user action.
     */
    public function handle(): int
    {
        $unbalanced = DB::table('stock_ledger_entries')
            ->select('stock_transaction_id', 'sku_id', DB::raw('COALESCE(lot_id, 0) as lot'))
            ->groupBy('stock_transaction_id', 'sku_id', DB::raw('COALESCE(lot_id, 0)'))
            ->havingRaw('SUM(quantity) <> 0')
            ->get();

        // Compare every cached balance with the ledger's total for the same bin, SKU, lot and
        // status. The totals are summed once and matched in memory: joining the balances to a
        // grouped ledger in SQL cannot use an index and takes hours on a large ledger.
        $totals = [];
        foreach (DB::table('stock_ledger_entries')
            ->select('location_id', 'sku_id', DB::raw('COALESCE(lot_id, 0) as lot'), 'stock_status', DB::raw('SUM(quantity) as total'))
            ->groupBy('location_id', 'sku_id', DB::raw('COALESCE(lot_id, 0)'), 'stock_status')
            ->cursor() as $row) {
            $totals["{$row->location_id}:{$row->sku_id}:{$row->lot}:{$row->stock_status}"] = $row->total;
        }

        $drift = collect();
        foreach (DB::table('stock_balances')->select('id', 'location_id', 'sku_id', 'lot_id', 'stock_status', 'quantity')->orderBy('id')->cursor() as $balance) {
            $key = "{$balance->location_id}:{$balance->sku_id}:{$balance->lot_id}:{$balance->stock_status}";
            $ledgerTotal = $totals[$key] ?? '0';
            unset($totals[$key]);
            if (bccomp((string) $balance->quantity, (string) $ledgerTotal, 4) !== 0) {
                $drift->push((object) ['id' => $balance->id, 'quantity' => $balance->quantity, 'ledger_total' => $ledgerTotal]);
            }
        }
        // Ledger stock with no balance row at all is drift too.
        foreach ($totals as $key => $total) {
            if (bccomp((string) $total, '0', 4) !== 0) {
                $drift->push((object) ['id' => "missing ({$key})", 'quantity' => '0', 'ledger_total' => $total]);
            }
        }

        if ($unbalanced->isEmpty() && $drift->isEmpty()) {
            $this->components->info('Ledger verified: every transaction balances and every cached balance matches.');

            return self::SUCCESS;
        }

        foreach ($unbalanced as $row) {
            $this->components->error("Transaction {$row->stock_transaction_id} does not balance for SKU {$row->sku_id}, lot {$row->lot}.");
        }
        foreach ($drift as $row) {
            $this->components->error("Balance {$row->id} holds {$row->quantity} but the ledger sums to {$row->ledger_total}. Run warepro:rebuild-balances.");
        }

        return self::FAILURE;
    }
}
