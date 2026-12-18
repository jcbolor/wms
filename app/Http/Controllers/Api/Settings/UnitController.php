<?php

namespace App\Http\Controllers\Api\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\UnitOfMeasureResource;
use App\Models\UnitOfMeasure;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Units of measure (piece, box, carton) a customer uses for its SKUs.
 */
class UnitController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UnitOfMeasureResource::collection(UnitOfMeasure::query()->orderBy('code')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $unitOfMeasure = UnitOfMeasure::create($this->validated($request));

        return (new UnitOfMeasureResource($unitOfMeasure))->response()->setStatusCode(201);
    }

    public function update(Request $request, UnitOfMeasure $unitOfMeasure): UnitOfMeasureResource
    {
        $unitOfMeasure->update($this->validated($request, $unitOfMeasure));

        return new UnitOfMeasureResource($unitOfMeasure);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?UnitOfMeasure $unitOfMeasure = null): array
    {
        $unique = fn (string $table) => Rule::unique($table)->where('customer_id', app(CurrentCustomer::class)->id())->ignore($unitOfMeasure);

        return $request->validate([
            'code' => ['required', 'string', 'max:10', $unique('units_of_measure')],
            'name' => ['required', 'string', 'max:50'],
        ], [
            'code.unique' => 'This code is already in use.',
        ]);
    }
}
