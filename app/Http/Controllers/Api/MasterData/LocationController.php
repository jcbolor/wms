<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Enums\LocationKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LocationController extends Controller
{
    /**
     * Locations of one warehouse. Virtual locations are left out unless asked for.
     */
    public function index(Request $request, Warehouse $warehouse): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', Rule::enum(LocationKind::class)],
            'include_virtual' => ['boolean'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:500'],
        ]);

        $locations = $warehouse->locations()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where(fn ($query) => $query
                ->whereLike('code', '%'.addcslashes($search, '\\%_').'%')
                ->orWhereLike('zone', '%'.addcslashes($search, '\\%_').'%')))
            ->when($filters['kind'] ?? null, fn ($query, string $kind) => $query->where('kind', $kind))
            ->unless($request->boolean('include_virtual'), fn ($query) => $query->whereNotIn('kind', LocationKind::virtual()))
            ->orderBy('zone')->orderBy('code')
            ->paginate($filters['per_page'] ?? 50)
            ->withQueryString();

        return LocationResource::collection($locations);
    }

    public function store(Request $request, Warehouse $warehouse): JsonResponse
    {
        $location = $warehouse->locations()->create($this->validated($request, $warehouse));

        return (new LocationResource($location))->response()->setStatusCode(201);
    }

    /**
     * @throws ValidationException
     */
    public function update(Request $request, Location $location): LocationResource
    {
        if ($location->isVirtual()) {
            throw ValidationException::withMessages(['location' => 'Virtual locations are managed by WarePro and cannot be edited.']);
        }

        $location->update($this->validated($request, $location->warehouse, $location));

        return new LocationResource($location);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Warehouse $warehouse, ?Location $location = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('locations')->where('warehouse_id', $warehouse->id)->ignore($location)],
            'zone' => ['nullable', 'string', 'max:40'],
            'kind' => ['required', Rule::in([LocationKind::Bin->value, LocationKind::Dock->value, LocationKind::Staging->value])],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'This warehouse already has a location with this code.',
        ]);
    }
}
