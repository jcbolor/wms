<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\User;
use App\Notifications\LedgerCheckFailed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

#[Signature('warepro:verify-ledger {--notify : Email each affected company\'s settings managers when the check fails}')]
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
            ->select('customer_id', 'stock_transaction_id', 'sku_id', DB::raw('COALESCE(lot_id, 0) as lot'))
            ->groupBy('customer_id', 'stock_transaction_id', 'sku_id', DB::raw('COALESCE(lot_id, 0)'))
            ->havingRaw('SUM(quantity) <> 0')
            ->get();

        // Compare every cached balance with the ledger's total for the same bin, SKU, lot and
        // status. The totals are summed once and matched in memory: joining the balances to a
        // grouped ledger in SQL cannot use an index and takes hours on a large ledger.
        $totals = [];
        foreach (DB::table('stock_ledger_entries')
            ->select('customer_id', 'location_id', 'sku_id', DB::raw('COALESCE(lot_id, 0) as lot'), 'stock_status', DB::raw('SUM(quantity) as total'))
            ->groupBy('customer_id', 'location_id', 'sku_id', DB::raw('COALESCE(lot_id, 0)'), 'stock_status')
            ->cursor() as $row) {
            $totals["{$row->customer_id}:{$row->location_id}:{$row->sku_id}:{$row->lot}:{$row->stock_status}"] = $row->total;
        }

        $drift = collect();
        foreach (DB::table('stock_balances')->select('id', 'customer_id', 'location_id', 'sku_id', 'lot_id', 'stock_status', 'quantity')->orderBy('id')->cursor() as $balance) {
            $key = "{$balance->customer_id}:{$balance->location_id}:{$balance->sku_id}:{$balance->lot_id}:{$balance->stock_status}";
            $ledgerTotal = $totals[$key] ?? '0';
            unset($totals[$key]);
            if (bccomp((string) $balance->quantity, (string) $ledgerTotal, 4) !== 0) {
                $drift->push((object) ['id' => $balance->id, 'customer_id' => $balance->customer_id, 'quantity' => $balance->quantity, 'ledger_total' => $ledgerTotal]);
            }
        }
        // Ledger stock with no balance row at all is drift too.
        foreach ($totals as $key => $total) {
            if (bccomp((string) $total, '0', 4) !== 0) {
                $drift->push((object) ['id' => "missing ({$key})", 'customer_id' => (int) strtok($key, ':'), 'quantity' => '0', 'ledger_total' => $total]);
            }
        }

        if ($unbalanced->isEmpty() && $drift->isEmpty()) {
            $this->components->info('Ledger verified: every transaction balances and every cached balance matches.');

            return self::SUCCESS;
        }

        $problems = collect()
            ->concat($unbalanced->map(fn ($row) => ['customer_id' => (int) $row->customer_id, 'text' => "Transaction {$row->stock_transaction_id} does not balance for SKU {$row->sku_id}, lot {$row->lot}."]))
            ->concat($drift->map(fn ($row) => ['customer_id' => (int) $row->customer_id, 'text' => "Balance {$row->id} holds {$row->quantity} but the ledger sums to {$row->ledger_total}. Run warepro:rebuild-balances."]));

        foreach ($problems as $problem) {
            $this->components->error($problem['text']);
        }

        if ($this->option('notify')) {
            $this->notifyCompanies($problems);
        }

        return self::FAILURE;
    }

    /**
     * Each affected company hears only about its own problems, from up to ten examples.
     *
     * @param  Collection<int, array{customer_id: int, text: string}>  $problems
     */
    private function notifyCompanies(Collection $problems): void
    {
        foreach ($problems->groupBy('customer_id') as $customerId => $own) {
            $recipients = User::query()
                ->where('customer_id', $customerId)
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $user) => $user->hasPermission(Permission::SettingsManage));

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new LedgerCheckFailed($own->count(), $own->take(10)->pluck('text')->all()));
            }
        }
    }
}
