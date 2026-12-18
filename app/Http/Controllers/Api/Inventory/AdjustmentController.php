<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\InventoryAdjustmentResource;
use App\Models\DocumentSequence;
use App\Models\InventoryAdjustment;
use App\Models\Location;
use App\Models\StockBalance;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\AvailableStock;
use App\Support\Stock\Qty;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdjustmentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless(Gate::any([Permission::AdjustmentsRequest->value, Permission::StockView->value]), Response::HTTP_FORBIDDEN);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        return InventoryAdjustmentResource::collection(
            InventoryAdjustment::query()
                ->with(['location', 'sku.product', 'lot', 'reason', 'requester'])
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 25)
                ->withQueryString(),
        );
    }

    /**
     * Request a quantity correction or a status change. It posts once the adjustment rule approves.
     *
     * @throws ValidationException
     */
    public function store(Request $request, ApprovalWorkflow $workflow, AvailableStock $available): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'kind' => ['required', Rule::in(['quantity', 'status'])],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('customer_id', $customerId)],
            'sku_id' => ['required', 'integer', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lot_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'not_in:0', 'decimal:0,4'],
            'from_status' => ['required_if:kind,status', 'nullable', Rule::enum(StockStatus::class)],
            'to_status' => ['required_if:kind,status', 'nullable', Rule::enum(StockStatus::class), 'different:from_status'],
            'reason_id' => ['required', 'integer', Rule::exists('adjustment_reasons', 'id')->where('customer_id', $customerId)->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'quantity.not_in' => 'Enter a quantity other than zero.',
            'to_status.different' => 'Choose a different status to move the stock to.',
        ]);

        $location = Location::query()->findOrFail($data['location_id']);
        if ($location->isVirtual()) {
            throw ValidationException::withMessages(['location_id' => 'Adjust stock in a real location.']);
        }

        $quantity = Qty::of($data['quantity']);
        if ($data['kind'] === 'status') {
            if (bccomp($quantity, '0', 4) < 0) {
                throw ValidationException::withMessages(['quantity' => 'A status change moves a positive quantity.']);
            }
            $held = Qty::of(StockBalance::query()->where('location_id', $location->id)->where('sku_id', $data['sku_id'])
                ->where('lot_id', $data['lot_id'] ?? 0)->where('stock_status', $data['from_status'])->value('quantity'));
            if (bccomp($quantity, $held, 4) > 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$this->format($held)} is ".strtolower(StockStatus::from($data['from_status'])->label())." in {$location->code}."]);
            }
        } elseif (bccomp($quantity, '0', 4) < 0) {
            $spare = $available->atLocation($location->id, $data['sku_id'], $data['lot_id'] ?? null);
            if (bccomp(ltrim($quantity, '-'), $spare, 4) > 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$this->format($spare)} can be removed from {$location->code}."]);
            }
        }

        $adjustment = DB::transaction(function () use ($data, $location, $request, $workflow, $quantity): InventoryAdjustment {
            $adjustment = InventoryAdjustment::create([
                ...$data,
                'quantity' => $quantity,
                'to_status' => $data['kind'] === 'status' ? $data['to_status'] : StockStatus::Available->value,
                'from_status' => $data['kind'] === 'status' ? $data['from_status'] : null,
                'warehouse_id' => $location->warehouse_id,
                'adjustment_no' => DocumentSequence::next('adjustment'),
                'status' => RequestStatus::PendingApproval,
                'requested_by' => $request->user()->id,
            ]);
            $workflow->submit($adjustment, $request->user());

            return $adjustment;
        });

        return (new InventoryAdjustmentResource($adjustment->fresh(['location', 'sku.product', 'lot', 'reason', 'requester', 'approvalRequest.decisions.user', 'approvalRequest.requester'])))
            ->response()->setStatusCode(201);
    }

    private function format(string $quantity): string
    {
        return Qty::format($quantity);
    }
}
