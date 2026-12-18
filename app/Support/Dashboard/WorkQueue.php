<?php

namespace App\Support\Dashboard;

use App\Enums\CycleCountStatus;
use App\Enums\LocationKind;
use App\Enums\PackageStatus;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\RequestStatus;
use App\Enums\ReturnStatus;
use App\Enums\StockRequestStatus;
use App\Enums\StockStatus;
use App\Models\CycleCount;
use App\Models\Package;
use App\Models\Receipt;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\StockReturn;
use App\Models\TransferRequest;
use App\Models\User;
use App\Support\Approvals\ApprovalWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The work waiting for a user, most urgent first. Shared by the dashboard and the
 * notification bell, so both always say the same thing.
 */
class WorkQueue
{
    /**
     * Work older than this is flagged as waiting long.
     */
    private const STALE_HOURS = 24;

    public function __construct(private ApprovalWorkflow $workflow) {}

    /**
     * Work waiting for this user, most urgent first.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        $items = [];

        $inbox = $this->workflow->inboxFor($user);
        if ($inbox->isNotEmpty()) {
            $overdue = $inbox->filter->isOverdue()->count();
            $items[] = $this->item('approvals', $inbox->count() === 1 ? 'approval waiting for you' : 'approvals waiting for you', $inbox->count(), $inbox->min('created_at'), ['name' => 'approvals'],
                $overdue ? ['text' => "{$overdue} overdue", 'level' => 'danger'] : null);
        }

        // Checks, recounts and verifications are for a second person, so the one who did
        // the first step is never asked to do them.
        $notMine = fn (string $column) => fn ($query) => $query->whereNull($column)->orWhere($column, '!=', $user->id);

        $queries = [
            [Permission::ReceivingPerform, 'to_count', 'receipt to count', 'receipts to count', Receipt::query()->where('status', ReceiptStatus::Draft), 'created_at', ['name' => 'receipts', 'query' => ['status' => 'draft']]],
            [Permission::ReceivingCheck, 'to_check', 'receipt to check', 'receipts to check', Receipt::query()->where('status', ReceiptStatus::Counted)->where($notMine('received_by')), 'received_at', ['name' => 'receipts', 'query' => ['status' => 'counted']]],
            [Permission::PutawayPerform, 'dock', 'line waiting on the dock', 'lines waiting on the dock', StockBalance::query()->whereHas('location', fn ($query) => $query->where('kind', LocationKind::Dock))->where('stock_status', StockStatus::Available)->where('quantity', '>', 0), 'stocked_at', ['name' => 'putaway']],
            [Permission::TransfersPerform, 'transfers', 'transfer to carry out', 'transfers to carry out', TransferRequest::query()->where('status', RequestStatus::Approved), 'updated_at', ['name' => 'transfers', 'query' => ['status' => 'approved']]],
            [Permission::PickingPerform, 'to_pick', 'request to pick', 'requests to pick', StockRequest::query()->whereIn('status', [StockRequestStatus::Allocated, StockRequestStatus::Picking]), 'allocated_at', ['name' => 'stock-requests', 'query' => ['status' => 'allocated,picking']]],
            [Permission::PackingPerform, 'to_pack', 'request to pack', 'requests to pack', StockRequest::query()->where('status', StockRequestStatus::Picked), 'picked_at', ['name' => 'stock-requests', 'query' => ['status' => 'picked']]],
            [Permission::PackingVerify, 'to_verify', 'box to verify', 'boxes to verify', Package::query()->where('status', PackageStatus::Sealed)->where('packed_by', '!=', $user->id), 'created_at', ['name' => 'stock-requests', 'query' => ['status' => 'picked']]],
            [Permission::DispatchPerform, 'to_dispatch', 'request ready to dispatch', 'requests ready to dispatch', StockRequest::query()->where('status', StockRequestStatus::Packed), 'packed_at', ['name' => 'stock-requests', 'query' => ['status' => 'packed']]],
            [Permission::DeliveriesConfirm, 'to_confirm', 'delivery to confirm', 'deliveries to confirm', StockRequest::query()->where('status', StockRequestStatus::Dispatched), 'dispatched_at', ['name' => 'stock-requests', 'query' => ['status' => 'dispatched']]],
            [Permission::CountsPerform, 'counts', 'count to do', 'counts to do', CycleCount::query()->where(fn ($query) => $query->where('status', CycleCountStatus::Open)->orWhere(fn ($query) => $query->where('status', CycleCountStatus::Recount)->where($notMine('counted_by')))), 'created_at', ['name' => 'cycle-counts', 'query' => ['status' => 'open,recount']]],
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
}
