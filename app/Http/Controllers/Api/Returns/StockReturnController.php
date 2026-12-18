<?php

namespace App\Http\Controllers\Api\Returns;

use App\Enums\Permission;
use App\Enums\ReturnDisposition;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StockReturnResource;
use App\Models\StockReturn;
use App\Models\Warehouse;
use App\Support\Returns\ReturnService;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StockReturnController extends Controller
{
    public function __construct(private ReturnService $returns) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeViewing();

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ReturnStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        return StockReturnResource::collection(
            StockReturn::query()
                ->with(['store', 'warehouse', 'receiver'])
                ->withCount('lines')
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 25)
                ->withQueryString(),
        );
    }

    public function show(StockReturn $stockReturn): StockReturnResource
    {
        $this->authorizeViewing();

        return new StockReturnResource($this->loaded($stockReturn));
    }

    public function store(Request $request): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('customer_id', $customerId)],
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('customer_id', $customerId)],
            'stock_request_id' => ['nullable', 'integer', Rule::exists('stock_requests', 'id')->where('customer_id', $customerId)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.sku_id' => ['required', 'integer', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'lines.*.condition_note' => ['nullable', 'string', 'max:255'],
        ]);

        $return = $this->returns->receive(Warehouse::query()->findOrFail($data['warehouse_id']), $request->user(), collect($data)->except('warehouse_id')->all());

        return (new StockReturnResource($this->loaded($return)))->response()->setStatusCode(201);
    }

    public function propose(Request $request, StockReturn $stockReturn): StockReturnResource
    {
        $data = $request->validate([
            'dispositions' => ['required', 'array'],
            'dispositions.*' => ['required', Rule::enum(ReturnDisposition::class)],
        ]);

        $this->returns->propose($stockReturn->load('lines'), $request->user(), $data['dispositions']);

        return new StockReturnResource($this->loaded($stockReturn));
    }

    private function authorizeViewing(): void
    {
        abort_unless(Gate::any([Permission::ReturnsReceive->value, Permission::StockView->value, Permission::ApprovalsView->value]), Response::HTTP_FORBIDDEN);
    }

    private function loaded(StockReturn $return): StockReturn
    {
        return $return->fresh(['store', 'warehouse', 'receiver', 'stockRequest', 'lines.sku.product', 'approvalRequest.decisions.user', 'approvalRequest.requester']);
    }
}
