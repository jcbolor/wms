<?php

namespace App\Support\Stock;

use App\Enums\Permission;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\StockLedgerEntry;
use App\Models\StockTransaction;
use App\Models\User;
use App\Notifications\WorkAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the people who hold an alert permission about stock: every movement (alerts.movements),
 * and corrections and low stock (alerts.stock). Pushed and kept on their Notifications page.
 */
class StockAlerts
{
    /**
     * Where each kind of source document opens; mirrors resources/js/lib/approvables.js.
     *
     * @var array<string, array{string, string}> morph type => [number attribute, path with {id}]
     */
    private const DOCUMENTS = [
        'receipt' => ['receipt_no', '/inbound/receipts/{id}'],
        'stock_request' => ['request_no', '/outbound/requests/{id}'],
        'cycle_count' => ['count_no', '/inventory/counts/{id}'],
        'transfer_request' => ['transfer_no', '/inventory/transfers'],
        'inventory_adjustment' => ['adjustment_no', '/inventory/adjustments'],
        'stock_return' => ['return_no', '/returns'],
    ];

    public function posted(StockTransaction $transaction): void
    {
        if (config('warepro.notifications_paused')) {
            return;
        }

        $transaction->loadMissing(['entries.location', 'entries.sku', 'warehouse', 'reference']);
        [$document, $path] = $this->document($transaction);
        $lines = $this->lines($transaction);

        $this->tell(Permission::AlertsMovements, $transaction, $transaction->posted_by,
            $transaction->type->label().($document ? " · {$document}" : ''), $lines, $path, "movement-{$transaction->id}");

        if (in_array($transaction->type, [StockTransactionType::Adjustment, StockTransactionType::CountAdjustment], true)) {
            $this->tell(Permission::AlertsStock, $transaction, $transaction->posted_by,
                'Stock corrected'.($document ? " · {$document}" : ''), $lines.($transaction->note ? " ({$transaction->note})" : ''), $path, "corrected-{$transaction->id}");
        }

        $this->lowStock($transaction);
    }

    /**
     * Each SKU whose on-hand stock in the warehouse just dropped below its minimum. Only the
     * crossing is told, so later movements below the minimum do not repeat it.
     */
    private function lowStock(StockTransaction $transaction): void
    {
        $changes = $transaction->entries
            ->filter(fn (StockLedgerEntry $entry) => ! $entry->location->isVirtual() && $entry->stock_status === StockStatus::Available && $entry->sku->min_quantity !== null)
            ->groupBy('sku_id');

        foreach ($changes as $entries) {
            /** @var Sku $sku */
            $sku = $entries->first()->sku;
            $change = $entries->reduce(fn (string $sum, StockLedgerEntry $entry) => bcadd($sum, Qty::of($entry->quantity), 4), '0');
            $after = Qty::of(StockBalance::query()
                ->where('warehouse_id', $transaction->warehouse_id)
                ->where('sku_id', $sku->id)
                ->where('stock_status', StockStatus::Available)
                ->where('is_virtual', false)
                ->sum('quantity'));
            $before = bcsub($after, $change, 4);
            $minimum = Qty::of($sku->min_quantity);

            if (bccomp($before, $minimum, 4) >= 0 && bccomp($after, $minimum, 4) < 0) {
                $this->tell(Permission::AlertsStock, $transaction, null,
                    "Low stock: {$sku->code}",
                    Qty::format($after).' left in '.$transaction->warehouse->name.' (minimum '.Qty::format($minimum).') · '.$sku->description(),
                    '/reports', "low-stock-{$transaction->warehouse_id}-{$sku->id}");
            }
        }
    }

    /**
     * "30 × SKU: DOCK → B-01-02" for each SKU moved, at most four.
     */
    private function lines(StockTransaction $transaction): string
    {
        $parts = $transaction->entries->groupBy('sku_id')->map(function (Collection $entries) {
            $place = fn (StockLedgerEntry $entry) => $entry->location->code.($entry->stock_status === StockStatus::Available ? '' : ' ('.strtolower($entry->stock_status->label()).')');
            $out = $entries->filter(fn ($entry) => bccomp(Qty::of($entry->quantity), '0', 4) < 0);
            $in = $entries->filter(fn ($entry) => bccomp(Qty::of($entry->quantity), '0', 4) > 0);
            $quantity = $in->reduce(fn (string $sum, $entry) => bcadd($sum, Qty::of($entry->quantity), 4), '0');

            return Qty::format($quantity).' × '.$entries->first()->sku->code.': '
                .$out->map($place)->unique()->join(', ').' → '.$in->map($place)->unique()->join(', ');
        })->values();

        return $parts->take(4)->join('; ').($parts->count() > 4 ? ' and '.($parts->count() - 4).' more' : '');
    }

    /**
     * @return array{string|null, string} the source document's number and where it opens
     */
    private function document(StockTransaction $transaction): array
    {
        $reference = $transaction->reference;
        $type = $transaction->reference_type;

        if ($reference === null) {
            return [null, '/reports'];
        }
        if ($type === 'delivery_shortfall') {
            return [null, "/outbound/requests/{$reference->stock_request_id}"];
        }
        if (! isset(self::DOCUMENTS[$type])) {
            return [null, '/reports'];
        }

        [$attribute, $path] = self::DOCUMENTS[$type];

        return [$reference->{$attribute}, str_replace('{id}', (string) $reference->getKey(), $path)];
    }

    private function tell(Permission $permission, StockTransaction $transaction, ?int $exceptUserId, string $title, string $body, string $path, string $tag): void
    {
        $recipients = User::query()
            ->where('customer_id', $transaction->customer_id)
            ->where('is_active', true)
            ->whereHas('roles.permissions', fn ($query) => $query->where('key', $permission->value))
            ->when($exceptUserId, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new WorkAlert($title, $body, $path, $tag));
        }
    }
}
