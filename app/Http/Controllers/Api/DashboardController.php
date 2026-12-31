<?php

namespace App\Http\Controllers\Api;

use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\StockRequestStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\StockTransaction;
use App\Models\User;
use App\Support\Dashboard\WorkQueue;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The dashboard: what needs the user's attention, how work is flowing, a stock snapshot
 * and recent activity. Each part appears only to people who can act on it or see it.
 */
class DashboardController extends Controller
{
    public function __construct(
        private WorkQueue $workQueue,
        private CostService $costs,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'attention' => $this->workQueue->forUser($user),
            'inbound' => $this->can($user, Permission::ReceivingPerform, Permission::ReceivingCheck, Permission::PutawayPerform, Permission::StockView) ? $this->inbound() : null,
            'outbound' => $this->can($user, Permission::StockRequestsView, Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform, Permission::StockView) ? $this->outbound() : null,
            'stock' => $this->can($user, Permission::StockView, Permission::ReportsView) ? $this->stock($user) : null,
            'activity' => $this->can($user, Permission::StockView) ? $this->activity() : null,
        ]]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inbound(): array
    {
        return [
            ['key' => 'to_count', 'label' => 'To count', 'count' => Receipt::query()->where('status', ReceiptStatus::Draft)->count(), 'route' => ['name' => 'receipts', 'query' => ['status' => 'draft']]],
            ['key' => 'to_check', 'label' => 'To check', 'count' => Receipt::query()->where('status', ReceiptStatus::Counted)->count(), 'route' => ['name' => 'receipts', 'query' => ['status' => 'counted']]],
            ['key' => 'discrepancy', 'label' => 'Discrepancy', 'count' => Receipt::query()->where('status', ReceiptStatus::Discrepancy)->count(), 'route' => ['name' => 'receipts', 'query' => ['status' => 'discrepancy']], 'tone' => 'warning'],
            ['key' => 'on_dock', 'label' => 'On the dock', 'count' => StockBalance::query()->whereHas('location', fn ($query) => $query->where('kind', LocationKind::Dock))->where('stock_status', StockStatus::Available)->where('quantity', '>', 0)->count(), 'route' => ['name' => 'putaway']],
            ['key' => 'received_today', 'label' => 'Received today', 'count' => Receipt::query()->where('status', ReceiptStatus::Completed)->where('completed_at', '>=', today())->where('completed_at', '<', today()->addDay())->count(), 'route' => ['name' => 'receipts', 'query' => ['status' => 'completed']], 'tone' => 'success'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function outbound(): array
    {
        $count = fn (StockRequestStatus ...$statuses) => StockRequest::query()->whereIn('status', $statuses)->count();

        return [
            ['key' => 'to_approve', 'label' => 'To approve', 'count' => $count(StockRequestStatus::PendingApproval), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'pending_approval']], 'tone' => 'warning'],
            ['key' => 'waiting_for_stock', 'label' => 'Waiting for stock', 'count' => $count(StockRequestStatus::Backordered), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'backordered']], 'tone' => 'warning'],
            ['key' => 'to_pick', 'label' => 'To pick', 'count' => $count(StockRequestStatus::Allocated, StockRequestStatus::Picking), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'allocated,picking']]],
            ['key' => 'to_pack', 'label' => 'To pack', 'count' => $count(StockRequestStatus::Picked), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'picked']]],
            ['key' => 'to_dispatch', 'label' => 'To dispatch', 'count' => $count(StockRequestStatus::Packed), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'packed']]],
            ['key' => 'on_the_way', 'label' => 'On the way', 'count' => $count(StockRequestStatus::Dispatched), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'dispatched']]],
            ['key' => 'delivered_today', 'label' => 'Delivered today', 'count' => StockRequest::query()->where('status', StockRequestStatus::Delivered)->where('delivered_at', '>=', today())->where('delivered_at', '<', today()->addDay())->count(), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'delivered']], 'tone' => 'success'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stock(User $user): array
    {
        $valueVisible = $user->can(Permission::CostsView->value);

        // The value reads every costed line of the stock ledger, and every open dashboard asks
        // again each minute, so one answer is shared by the company's people for a short while.
        return Cache::remember(
            sprintf('dashboard-stock:%d:%d', app(CurrentCustomer::class)->id(), $valueVisible),
            (int) config('warepro.cache.dashboard_stock_seconds'),
            fn (): array => $this->stockSnapshot($valueVisible),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function stockSnapshot(bool $valueVisible): array
    {
        $physical = StockBalance::query()->where('is_virtual', false)->where('quantity', '>', 0);

        // Value only for people who may see costs, and only when something has a cost:
        // a stock value of 0 for uncosted stock would be wrong, not just unknown.
        $value = null;
        if ($valueVisible) {
            $costs = $this->costs->averageCosts();
            foreach ((clone $physical)->selectRaw('sku_id, SUM(quantity) as total')->groupBy('sku_id')->pluck('total', 'sku_id') as $skuId => $total) {
                $skuValue = $this->costs->valueAt($costs[$skuId] ?? null, (string) $total);
                $value = $skuValue === null ? $value : bcadd($value ?? '0', $skuValue, 2);
            }
        }

        return [
            'units_on_hand' => Qty::format(Qty::of((clone $physical)->sum('quantity'))),
            'skus_in_stock' => (clone $physical)->where('stock_status', StockStatus::Available)->distinct()->count('sku_id'),
            'quarantine_units' => Qty::format(Qty::of((clone $physical)->where('stock_status', StockStatus::Quarantine)->sum('quantity'))),
            'value' => $value,
            'value_visible' => $valueVisible,
        ];
    }

    /**
     * The latest stock movements: who did what, to which document, how many units.
     * Every posting balances, so the units that arrived somewhere are the units that moved,
     * also when they left the warehouse.
     *
     * @return list<array<string, mixed>>
     */
    private function activity(): array
    {
        $numbers = [
            'receipt' => 'receipt_no', 'transfer_request' => 'transfer_no', 'inventory_adjustment' => 'adjustment_no',
            'cycle_count' => 'count_no', 'stock_request' => 'request_no', 'stock_return' => 'return_no',
        ];

        return StockTransaction::query()
            ->with(['poster', 'reference', 'entries'])
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (StockTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type->label(),
                'document' => isset($numbers[$transaction->reference_type]) ? $transaction->reference?->{$numbers[$transaction->reference_type]} : null,
                'units' => Qty::format($transaction->entries
                    ->filter(fn ($entry) => bccomp((string) $entry->quantity, '0', 4) > 0)
                    ->reduce(fn ($sum, $entry) => bcadd($sum, (string) $entry->quantity, 4), '0')),
                'by' => $transaction->poster?->name,
                'posted_at' => $transaction->posted_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    private function can(User $user, Permission ...$permissions): bool
    {
        return collect($permissions)->contains(fn (Permission $permission) => $user->can($permission->value));
    }
}
