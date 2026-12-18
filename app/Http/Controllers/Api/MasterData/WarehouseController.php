<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Enums\LocationKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return WarehouseResource::collection(
            Warehouse::query()->withCount(['locations' => fn ($query) => $query->where('kind', LocationKind::Bin)])->orderBy('code')->get(),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $warehouse = Warehouse::create($this->validated($request));

        return (new WarehouseResource($warehouse))->response()->setStatusCode(201);
    }

    public function update(Request $request, Warehouse $warehouse): WarehouseResource
    {
        $warehouse->update($this->validated($request, $warehouse));

        return new WarehouseResource($warehouse);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Warehouse $warehouse = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('warehouses')->where('customer_id', app(CurrentCustomer::class)->id())->ignore($warehouse)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);
    }
}
