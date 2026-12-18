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

        $drift = DB::table('stock_balances as balances')
            ->leftJoinSub(
                DB::table('stock_ledger_entries')
                    ->select('location_id', 'sku_id', DB::raw('COALESCE(lot_id, 0) as lot'), 'stock_status', DB::raw('SUM(quantity) as total'))
                    ->groupBy('location_id', 'sku_id', DB::raw('COALESCE(lot_id, 0)'), 'stock_status'),
                'ledger',
                fn ($join) => $join->on('ledger.location_id', '=', 'balances.location_id')
                    ->on('ledger.sku_id', '=', 'balances.sku_id')
                    ->on('ledger.lot', '=', 'balances.lot_id')
                    ->on('ledger.stock_status', '=', 'balances.stock_status'),
            )
            ->whereRaw('balances.quantity <> COALESCE(ledger.total, 0)')
            ->select('balances.id', 'balances.quantity', DB::raw('COALESCE(ledger.total, 0) as ledger_total'))
            ->get();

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
