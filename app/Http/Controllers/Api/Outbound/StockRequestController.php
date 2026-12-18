<?php

namespace App\Http\Controllers\Api\Outbound;

use App\Enums\Permission;
use App\Enums\StockRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StockRequestResource;
use App\Models\DocumentSequence;
use App\Models\Package;
use App\Models\StockRequest;
use App\Models\StockReservation;
use App\Rules\StatusList;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Outbound\OutboundService;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StockRequestController extends Controller
{
    public function __construct(private OutboundService $outbound) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeViewing();

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:200', new StatusList(StockRequestStatus::class)],
            'store_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        return StockRequestResource::collection(
            StockRequest::query()
                ->with(['store', 'warehouse', 'requester'])
                ->withCount('lines')
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->whereIn('status', StatusList::values($status)))
                ->when($filters['store_id'] ?? null, fn ($query, int $storeId) => $query->where('store_id', $storeId))
                ->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 25)
                ->withQueryString(),
        );
    }

    public function show(StockRequest $stockRequest): StockRequestResource
    {
        $this->authorizeViewing();

        return new StockRequestResource($this->loaded($stockRequest));
    }

    public function store(Request $request, ApprovalWorkflow $workflow): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('customer_id', $customerId)],
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('customer_id', $customerId)->where('is_active', true)],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.sku_id' => ['required', 'integer', 'distinct', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ], [
            'lines.required' => 'Add at least one item.',
            'lines.*.sku_id.distinct' => 'Each item can only be listed once.',
        ]);

        $stockRequest = DB::transaction(function () use ($data, $request, $workflow): StockRequest {
            $stockRequest = StockRequest::create([
                ...collect($data)->except('lines')->all(),
                'request_no' => DocumentSequence::next('stock_request'),
                'status' => StockRequestStatus::PendingApproval,
                'requested_by' => $request->user()->id,
            ]);
            $stockRequest->lines()->createMany($data['lines']);
            $workflow->submit($stockRequest->load('lines'), $request->user());

            return $stockRequest;
        });

        return (new StockRequestResource($this->loaded($stockRequest)))->response()->setStatusCode(201);
    }

    public function pick(Request $request, StockRequest $stockRequest): StockRequestResource
    {
        $data = $request->validate([
            'pick_id' => ['required', 'integer'],
            'scanned_location_id' => ['required', 'integer'],
            'scanned_sku_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'short' => ['boolean'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        $allocation = StockReservation::query()->with(['location', 'sku', 'reservable'])->findOrFail($data['pick_id']);
        $this->outbound->pick($stockRequest->load('warehouse'), $allocation, $request->user(), $data['scanned_location_id'], $data['scanned_sku_id'], (string) $data['quantity'], $request->boolean('short'), $data['idempotency_key']);

        return new StockRequestResource($this->loaded($stockRequest));
    }

    public function pack(Request $request, StockRequest $stockRequest): StockRequestResource
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $this->outbound->pack($stockRequest, $request->user(), $data['items']);

        return new StockRequestResource($this->loaded($stockRequest));
    }

    public function unpack(Package $package): StockRequestResource
    {
        $stockRequest = $package->stockRequest;
        $this->outbound->unpack($package->load('items'));

        return new StockRequestResource($this->loaded($stockRequest));
    }

    public function verify(Request $request, Package $package): StockRequestResource
    {
        $data = $request->validate(['counts' => ['required', 'array'], 'counts.*' => ['numeric', 'min:0']]);

        $this->outbound->verify($package->load('items'), $request->user(), $data['counts']);

        return new StockRequestResource($this->loaded($package->stockRequest));
    }

    public function dispatch(Request $request, StockRequest $stockRequest): StockRequestResource
    {
        $data = $request->validate([
            'driver_name' => ['required', 'string', 'max:255'],
            'vehicle_plate' => ['required', 'string', 'max:20'],
            'helper_name' => ['nullable', 'string', 'max:255'],
        ]);

        $this->outbound->dispatch($stockRequest->load('warehouse'), $request->user(), $data);

        return new StockRequestResource($this->loaded($stockRequest));
    }

    public function receive(Request $request, Package $package): StockRequestResource
    {
        $data = $request->validate([
            'received' => ['required', 'array'],
            'received.*' => ['numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->outbound->receive($package->load('items'), $request->user(), $data['received'], $data['note'] ?? null);

        return new StockRequestResource($this->loaded($package->stockRequest));
    }

    /**
     * Ask to write off what the store did not receive, and optionally send it again.
     */
    public function shortfall(Request $request, StockRequest $stockRequest, ApprovalWorkflow $workflow): StockRequestResource
    {
        $data = $request->validate([
            'resend' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($stockRequest, $request, $data, $workflow): void {
            $shortfall = $this->outbound->raiseShortfall($stockRequest, $request->user(), $data['resend'], $data['note'] ?? null);
            $workflow->submit($shortfall, $request->user());
        });

        return new StockRequestResource($this->loaded($stockRequest));
    }

    public function cancel(StockRequest $stockRequest): Response
    {
        $this->outbound->cancel($stockRequest);

        return response()->noContent();
    }

    private function authorizeViewing(): void
    {
        abort_unless(Gate::any([
            Permission::StockRequestsView->value, Permission::StockRequestsCreate->value, Permission::PickingPerform->value,
            Permission::PackingPerform->value, Permission::PackingVerify->value, Permission::DispatchPerform->value,
        ]), Response::HTTP_FORBIDDEN);
    }

    private function loaded(StockRequest $stockRequest): StockRequest
    {
        return $stockRequest->fresh([
            'store', 'warehouse', 'requester', 'backorderOf', 'backorders',
            'lines.sku.product', 'lines.sku.baseUnit', 'lines.reservations.location', 'lines.reservations.lot',
            'packages.items.sku', 'packages.packer', 'packages.verifier', 'packages.receiver',
            'dispatch.dispatcher', 'shortfalls.items.sku', 'shortfalls.requester', 'shortfalls.resendRequest',
            'shortfalls.approvalRequest.decisions.user', 'shortfalls.approvalRequest.requester',
            'approvalRequest.decisions.user', 'approvalRequest.requester',
        ]);
    }
}
