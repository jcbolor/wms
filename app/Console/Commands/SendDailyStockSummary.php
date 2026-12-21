<?php

namespace App\Console\Commands;

use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockTransactionType;
use App\Models\Customer;
use App\Models\StockTransaction;
use App\Models\User;
use App\Notifications\WorkAlert;
use App\Support\Stock\Qty;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

#[Signature('warepro:daily-stock-summary')]
#[Description('Tell each company\'s stock-alert holders what moved yesterday')]
class SendDailyStockSummary extends Command
{
    public function handle(CurrentCustomer $currentCustomer): int
    {
        // "Yesterday" on the warehouse's clock (SCHEDULE_TIMEZONE), stored times are in UTC.
        $zone = config('app.schedule_timezone') ?: config('app.timezone');
        $from = now($zone)->subDay()->startOfDay()->utc();
        $to = $from->copy()->addDay();

        foreach (Customer::query()->where('is_active', true)->get() as $customer) {
            $currentCustomer->runAs($customer->id, fn () => $this->summarise($customer, $from, $to));
        }

        return self::SUCCESS;
    }

    private function summarise(Customer $customer, mixed $from, mixed $to): void
    {
        $byType = StockTransaction::query()
            ->whereBetween('posted_at', [$from, $to])
            ->selectRaw('type, count(*) as transactions')
            ->groupBy('type')
            ->pluck('transactions', 'type');

        if ($byType->isEmpty()) {
            return;
        }

        $count = fn (StockTransactionType ...$types) => collect($types)->sum(fn ($type) => (int) ($byType[$type->value] ?? 0));
        $units = fn (array $types, bool $net) => Qty::of(DB::table('stock_ledger_entries')
            ->join('stock_transactions', 'stock_transactions.id', '=', 'stock_ledger_entries.stock_transaction_id')
            ->join('locations', 'locations.id', '=', 'stock_ledger_entries.location_id')
            ->where('stock_ledger_entries.customer_id', $customer->id)
            ->whereIn('stock_transactions.type', array_map(fn ($type) => $type->value, $types))
            ->whereBetween('stock_transactions.posted_at', [$from, $to])
            ->whereNotIn('locations.kind', array_map(fn (LocationKind $kind) => $kind->value, LocationKind::virtual()))
            ->when(! $net, fn ($query) => $query->where('stock_ledger_entries.quantity', '>', 0))
            ->sum('stock_ledger_entries.quantity'));

        $parts = array_filter([
            ($n = $count(StockTransactionType::Receipt)) ? "{$n} ".($n === 1 ? 'delivery' : 'deliveries').' posted ('.Qty::format($units([StockTransactionType::Receipt], false)).' units)' : null,
            ($n = $count(StockTransactionType::Dispatch)) ? "{$n} dispatched" : null,
            ($n = $count(StockTransactionType::Transfer)) ? "{$n} bin ".($n === 1 ? 'transfer' : 'transfers') : null,
            ($n = $count(StockTransactionType::Adjustment, StockTransactionType::CountAdjustment)) ? "{$n} ".($n === 1 ? 'correction' : 'corrections').' ('.$this->signed($units([StockTransactionType::Adjustment, StockTransactionType::CountAdjustment], true)).' units)' : null,
            ($n = $count(StockTransactionType::Return)) ? "{$n} ".($n === 1 ? 'return' : 'returns') : null,
        ]);
        $total = $byType->sum();

        $recipients = User::query()
            ->where('customer_id', $customer->id)
            ->where('is_active', true)
            ->whereHas('roles.permissions', fn ($query) => $query->where('key', Permission::AlertsStock->value))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new WorkAlert(
                'Yesterday in the warehouse',
                ($parts ? implode(', ', $parts).'. ' : '')."{$total} stock ".($total === 1 ? 'movement' : 'movements').' in all.',
                '/reports',
                'daily-summary',
            ));
        }
    }

    private function signed(string $quantity): string
    {
        return (bccomp($quantity, '0', 4) > 0 ? '+' : '').Qty::format($quantity);
    }
}
