<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Enums\CycleCountStatus;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\CycleCountResource;
use App\Models\CycleCount;
use App\Models\Location;
use App\Models\Warehouse;
use App\Rules\StatusList;
use App\Support\Inventory\CycleCountService;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CycleCountController extends Controller
{
    public function __construct(private CycleCountService $counts) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeViewing();

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:200', new StatusList(CycleCountStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        return CycleCountResource::collection(
            CycleCount::query()
                ->with('warehouse')
                ->withCount('lines')
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->whereIn('status', StatusList::values($status)))
                ->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 25)
                ->withQueryString(),
        );
    }

    public function show(CycleCount $cycleCount): CycleCountResource
    {
        $this->authorizeViewing();

        return new CycleCountResource($this->loaded($cycleCount));
    }

    /**
     * Plan a count: the chosen bins, or every bin of a zone.
     *
     * @throws ValidationException
     */
    public function store(Request $request): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('customer_id', $customerId)],
            'zone' => ['nullable', 'string', 'max:40', 'required_without:location_ids'],
            'location_ids' => ['nullable', 'array', 'required_without:zone'],
            'location_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $locationIds = Location::query()
            ->where('warehouse_id', $data['warehouse_id'])
            ->where('kind', LocationKind::Bin)
            ->when($data['zone'] ?? null, fn ($query, string $zone) => $query->where('zone', $zone))
            ->when($data['location_ids'] ?? null, fn ($query, array $ids) => $query->whereIn('id', $ids))
            ->pluck('id')
            ->all();

        if ($locationIds === []) {
            throw ValidationException::withMessages(['location_ids' => 'No bins match. Choose bins or a zone of this warehouse.']);
        }

        $count = $this->counts->create(Warehouse::query()->findOrFail($data['warehouse_id']), $locationIds, $request->user(), $data['note'] ?? null);

        return (new CycleCountResource($this->loaded($count)))->response()->setStatusCode(201);
    }

    public function addLine(Request $request, CycleCount $cycleCount): CycleCountResource
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('customer_id', $customerId)->where('warehouse_id', $cycleCount->warehouse_id)],
            'sku_id' => ['required', 'integer', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lot_id' => ['nullable', 'integer'],
        ]);

        $this->counts->addFound($cycleCount, $data['location_id'], $data['sku_id'], $data['lot_id'] ?? null);

        return new CycleCountResource($this->loaded($cycleCount));
    }

    public function count(Request $request, CycleCount $cycleCount): CycleCountResource
    {
        $data = $request->validate(['lines' => ['required', 'array'], 'lines.*' => ['required', 'numeric', 'min:0', 'decimal:0,4']]);

        return new CycleCountResource($this->loaded($this->counts->submitCount($cycleCount->load('lines'), $request->user(), $data['lines'])));
    }

    public function recount(Request $request, CycleCount $cycleCount): CycleCountResource
    {
        $data = $request->validate(['lines' => ['required', 'array'], 'lines.*' => ['required', 'numeric', 'min:0', 'decimal:0,4']]);

        return new CycleCountResource($this->loaded($this->counts->submitRecount($cycleCount->load('lines'), $request->user(), $data['lines'])));
    }

    /**
     * @throws ValidationException
     */
    public function cancel(CycleCount $cycleCount): Response
    {
        if (! in_array($cycleCount->status, [CycleCountStatus::Open, CycleCountStatus::Recount], true)) {
            throw ValidationException::withMessages(['count' => 'Only a count still being counted can be cancelled.']);
        }

        $cycleCount->update(['status' => CycleCountStatus::Cancelled]);

        return response()->noContent();
    }

    private function authorizeViewing(): void
    {
        abort_unless(Gate::any([Permission::CountsManage->value, Permission::CountsPerform->value, Permission::StockView->value]), Response::HTTP_FORBIDDEN);
    }

    private function loaded(CycleCount $count): CycleCount
    {
        return $count->fresh(['warehouse', 'counter', 'recounter', 'lines.location', 'lines.sku.product', 'lines.sku.baseUnit', 'lines.lot', 'approvalRequest.decisions.user', 'approvalRequest.requester']);
    }
}
