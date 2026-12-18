<?php

namespace App\Http\Controllers\Api;

use App\Enums\CycleCountStatus;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\RequestStatus;
use App\Enums\ReturnStatus;
use App\Enums\StockRequestStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\CycleCount;
use App\Models\Receipt;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\StockReturn;
use App\Models\StockTransaction;
use App\Models\TransferRequest;
use App\Models\User;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The dashboard: what needs the user's attention, how work is flowing, a stock snapshot
 * and recent activity. Each part appears only to people who can act on it or see it.
 */
class DashboardController extends Controller
{
    /**
     * Work older than this is flagged as waiting long.
     */
    private const STALE_HOURS = 24;

    public function __construct(
        private ApprovalWorkflow $workflow,
        private CostService $costs,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'attention' => $this->attention($user),
            'inbound' => $this->can($user, Permission::ReceivingPerform, Permission::ReceivingCheck, Permission::PutawayPerform, Permission::StockView) ? $this->inbound() : null,
            'outbound' => $this->can($user, Permission::StockRequestsView, Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform, Permission::StockView) ? $this->outbound() : null,
            'stock' => $this->can($user, Permission::StockView, Permission::ReportsView) ? $this->stock($user) : null,
            'activity' => $this->can($user, Permission::StockView) ? $this->activity() : null,
        ]]);
    }

    /**
     * Work waiting for this user, most urgent first.
     *
     * @return list<array<string, mixed>>
     */
    private function attention(User $user): array
    {
        $items = [];

        $inbox = $this->workflow->inboxFor($user);
        if ($inbox->isNotEmpty()) {
            $overdue = $inbox->filter->isOverdue()->count();
            $items[] = $this->item('approvals', $inbox->count() === 1 ? 'approval waiting for you' : 'approvals waiting for you', $inbox->count(), $inbox->min('created_at'), ['name' => 'approvals'],
                $overdue ? ['text' => "{$overdue} overdue", 'level' => 'danger'] : null);
        }

        $queries = [
            [Permission::ReceivingPerform, 'to_count', 'receipt to count', 'receipts to count', Receipt::query()->where('status', ReceiptStatus::Draft), 'created_at', ['name' => 'receipts', 'query' => ['status' => 'draft']]],
            [Permission::ReceivingCheck, 'to_check', 'receipt to check', 'receipts to check', Receipt::query()->where('status', ReceiptStatus::Counted), 'received_at', ['name' => 'receipts', 'query' => ['status' => 'counted']]],
            [Permission::PutawayPerform, 'dock', 'line waiting on the dock', 'lines waiting on the dock', StockBalance::query()->whereHas('location', fn ($query) => $query->where('kind', LocationKind::Dock))->where('stock_status', StockStatus::Available)->where('quantity', '>', 0), 'stocked_at', ['name' => 'putaway']],
            [Permission::TransfersPerform, 'transfers', 'transfer to carry out', 'transfers to carry out', TransferRequest::query()->where('status', RequestStatus::Approved), 'updated_at', ['name' => 'transfers', 'query' => ['status' => 'approved']]],
            [Permission::PickingPerform, 'to_pick', 'request to pick', 'requests to pick', StockRequest::query()->whereIn('status', [StockRequestStatus::Allocated, StockRequestStatus::Picking]), 'allocated_at', ['name' => 'stock-requests', 'query' => ['status' => 'allocated,picking']]],
            [Permission::PackingPerform, 'to_pack', 'request to pack', 'requests to pack', StockRequest::query()->where('status', StockRequestStatus::Picked), 'picked_at', ['name' => 'stock-requests', 'query' => ['status' => 'picked']]],
            [Permission::DispatchPerform, 'to_dispatch', 'request ready to dispatch', 'requests ready to dispatch', StockRequest::query()->where('status', StockRequestStatus::Packed), 'packed_at', ['name' => 'stock-requests', 'query' => ['status' => 'packed']]],
            [Permission::DeliveriesConfirm, 'to_confirm', 'delivery to confirm', 'deliveries to confirm', StockRequest::query()->where('status', StockRequestStatus::Dispatched), 'dispatched_at', ['name' => 'stock-requests', 'query' => ['status' => 'dispatched']]],
            [Permission::CountsPerform, 'counts', 'count to do', 'counts to do', CycleCount::query()->whereIn('status', [CycleCountStatus::Open, CycleCountStatus::Recount]), 'created_at', ['name' => 'cycle-counts', 'query' => ['status' => 'open,recount']]],
            [Permission::ReturnsReceive, 'returns', 'return to decide', 'returns to decide', StockReturn::query()->where('status', ReturnStatus::AwaitingDisposition), 'received_at', ['name' => 'returns']],
        ];

        foreach ($queries as [$permission, $key, $singular, $plural, $query, $ageColumn, $route]) {
            if (! $user->can($permission->value)) {
                continue;
            }

            /** @var Builder $query */
            $count = (clone $query)->count();
            if ($count === 0) {
                continue;
            }

            $flag = null;
            if (in_array($key, ['to_pick', 'to_pack', 'to_dispatch'], true)) {
                $urgent = (clone $query)->whereNotNull('needed_by')->whereDate('needed_by', '<=', today()->addDay())->count();
                $flag = $urgent ? ['text' => "{$urgent} needed by tomorrow", 'level' => 'warning'] : null;
            }

            $items[] = $this->item($key, $count === 1 ? $singular : $plural, $count, (clone $query)->min($ageColumn), $route, $flag);
        }

        $rank = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn ($a, $b) => [$rank[$a['level']], $a['oldest_at'] ?? ''] <=> [$rank[$b['level']], $b['oldest_at'] ?? '']);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $route
     * @param  array{text: string, level: string}|null  $flag
     * @return array<string, mixed>
     */
    private function item(string $key, string $label, int $count, mixed $oldest, array $route, ?array $flag = null): array
    {
        $oldestAt = $oldest ? Carbon::parse($oldest) : null;
        $stale = $oldestAt?->lt(now()->subHours(self::STALE_HOURS)) ?? false;

        return [
            'key' => $key,
            'label' => $label,
            'count' => $count,
            'oldest_at' => $oldestAt?->toIso8601String(),
            'flag' => $flag,
            'level' => $flag['level'] ?? ($stale ? 'warning' : 'info'),
            'route' => $route,
        ];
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
            ['key' => 'received_today', 'label' => 'Received today', 'count' => Receipt::query()->where('status', ReceiptStatus::Completed)->whereDate('completed_at', today())->count(), 'route' => ['name' => 'receipts', 'query' => ['status' => 'completed']], 'tone' => 'success'],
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
            ['key' => 'to_pick', 'label' => 'To pick', 'count' => $count(StockRequestStatus::Allocated, StockRequestStatus::Picking), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'allocated,picking']]],
            ['key' => 'to_pack', 'label' => 'To pack', 'count' => $count(StockRequestStatus::Picked), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'picked']]],
            ['key' => 'to_dispatch', 'label' => 'To dispatch', 'count' => $count(StockRequestStatus::Packed), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'packed']]],
            ['key' => 'on_the_way', 'label' => 'On the way', 'count' => $count(StockRequestStatus::Dispatched), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'dispatched']]],
            ['key' => 'delivered_today', 'label' => 'Delivered today', 'count' => StockRequest::query()->where('status', StockRequestStatus::Delivered)->whereDate('delivered_at', today())->count(), 'route' => ['name' => 'stock-requests', 'query' => ['status' => 'delivered']], 'tone' => 'success'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stock(User $user): array
    {
        $physical = StockBalance::query()->where('is_virtual', false)->where('quantity', '>', 0);

        // Value only for people who may see costs, and only when something has a cost:
        // a stock value of 0 for uncosted stock would be wrong, not just unknown.
        $value = null;
        $valueVisible = $user->can(Permission::CostsView->value);
        if ($valueVisible) {
            foreach ((clone $physical)->selectRaw('sku_id, SUM(quantity) as total')->groupBy('sku_id')->pluck('total', 'sku_id') as $skuId => $total) {
                $skuValue = $this->costs->valueOf($skuId, (string) $total);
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
            ->with(['poster', 'reference', 'entries.location'])
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (StockTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type->label(),
                'document' => isset($numbers[$transaction->reference_type]) ? $transaction->reference?->{$numbers[$transaction->reference_type]} : null,
                'units' => Qty::format($transaction->entries
                    ->filter(fn ($entry) => ! $entry->location->isVirtual() && bccomp((string) $entry->quantity, '0', 4) > 0)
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
