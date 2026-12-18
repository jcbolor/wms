<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permission;
use App\Enums\StockRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\StockRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The calendar in the top bar: open stock requests by the date the store needs them.
 */
class CalendarController extends Controller
{
    private const DAYS_AHEAD = 14;

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(Gate::any([
            Permission::StockRequestsView->value, Permission::StockRequestsCreate->value, Permission::PickingPerform->value,
            Permission::PackingPerform->value, Permission::DispatchPerform->value, Permission::DeliveriesConfirm->value,
        ]), Response::HTTP_FORBIDDEN);

        $finished = [StockRequestStatus::Delivered, StockRequestStatus::Rejected, StockRequestStatus::Cancelled];

        $requests = StockRequest::query()
            ->with('store')
            ->whereNotNull('needed_by')
            ->whereNotIn('status', $finished)
            ->whereDate('needed_by', '<=', today()->addDays(self::DAYS_AHEAD))
            ->orderBy('needed_by')
            ->orderBy('id')
            ->limit(100)
            ->get();

        return response()->json(['data' => $requests->map(fn (StockRequest $stockRequest) => [
            'id' => $stockRequest->id,
            'request_no' => $stockRequest->request_no,
            'store' => $stockRequest->store->name,
            'status' => $stockRequest->status->value,
            'status_label' => $stockRequest->status->label(),
            'needed_by' => $stockRequest->needed_by->toDateString(),
            'overdue' => $stockRequest->needed_by->isBefore(today()),
        ])->values()]);
    }
}
