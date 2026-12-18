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
use App\Models\TransferRequest;
use App\Support\Approvals\ApprovalWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Work waiting at each stage, for the dashboard. Each figure appears only to people who
 * can act on it.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ApprovalWorkflow $workflow): JsonResponse
    {
        $user = $request->user();
        $can = fn (Permission ...$permissions) => collect($permissions)->contains(fn ($permission) => $user->can($permission->value));
        $tiles = [];

        $tiles[] = ['key' => 'approvals', 'label' => 'Waiting for your approval', 'count' => $workflow->inboxFor($user)->count(), 'route' => 'approvals'];

        if ($can(Permission::ReceivingPerform)) {
            $tiles[] = ['key' => 'to_count', 'label' => 'Receipts to count', 'count' => Receipt::query()->where('status', ReceiptStatus::Draft)->count(), 'route' => 'receipts'];
        }
        if ($can(Permission::ReceivingCheck)) {
            $tiles[] = ['key' => 'to_check', 'label' => 'Receipts to check', 'count' => Receipt::query()->where('status', ReceiptStatus::Counted)->count(), 'route' => 'receipts'];
        }
        if ($can(Permission::PutawayPerform)) {
            $tiles[] = ['key' => 'dock', 'label' => 'Lines waiting on the dock', 'count' => StockBalance::query()
                ->whereHas('location', fn ($query) => $query->where('kind', LocationKind::Dock))
                ->where('stock_status', StockStatus::Available)->where('quantity', '>', 0)->count(), 'route' => 'putaway'];
        }
        if ($can(Permission::TransfersPerform)) {
            $tiles[] = ['key' => 'transfers', 'label' => 'Transfers to carry out', 'count' => TransferRequest::query()->where('status', RequestStatus::Approved)->count(), 'route' => 'transfers'];
        }
        if ($can(Permission::PickingPerform)) {
            $tiles[] = ['key' => 'to_pick', 'label' => 'Requests to pick', 'count' => StockRequest::query()->whereIn('status', [StockRequestStatus::Allocated, StockRequestStatus::Picking])->count(), 'route' => 'stock-requests'];
        }
        if ($can(Permission::PackingPerform, Permission::PackingVerify)) {
            $tiles[] = ['key' => 'to_pack', 'label' => 'Requests to pack', 'count' => StockRequest::query()->where('status', StockRequestStatus::Picked)->count(), 'route' => 'stock-requests'];
        }
        if ($can(Permission::DispatchPerform)) {
            $tiles[] = ['key' => 'to_dispatch', 'label' => 'Ready to dispatch', 'count' => StockRequest::query()->where('status', StockRequestStatus::Packed)->count(), 'route' => 'stock-requests'];
        }
        if ($can(Permission::DeliveriesConfirm, Permission::StockRequestsCreate)) {
            $tiles[] = ['key' => 'on_the_way', 'label' => 'Deliveries on the way', 'count' => StockRequest::query()->where('status', StockRequestStatus::Dispatched)->count(), 'route' => 'stock-requests'];
        }
        if ($can(Permission::CountsPerform)) {
            $tiles[] = ['key' => 'counts', 'label' => 'Counts to do', 'count' => CycleCount::query()->whereIn('status', [CycleCountStatus::Open, CycleCountStatus::Recount])->count(), 'route' => 'cycle-counts'];
        }
        if ($can(Permission::ReturnsReceive)) {
            $tiles[] = ['key' => 'returns', 'label' => 'Returns to decide', 'count' => StockReturn::query()->where('status', ReturnStatus::AwaitingDisposition)->count(), 'route' => 'returns'];
        }

        return response()->json(['data' => ['tiles' => $tiles]]);
    }
}
