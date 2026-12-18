<?php

namespace App\Http\Controllers\Api\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdjustmentReasonResource;
use App\Models\AdjustmentReason;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Reasons people choose from when requesting an inventory adjustment.
 */
class AdjustmentReasonController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return AdjustmentReasonResource::collection(AdjustmentReason::query()->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $adjustmentReason = AdjustmentReason::create($this->validated($request));

        return (new AdjustmentReasonResource($adjustmentReason))->response()->setStatusCode(201);
    }

    public function update(Request $request, AdjustmentReason $adjustmentReason): AdjustmentReasonResource
    {
        $adjustmentReason->update($this->validated($request, $adjustmentReason));

        return new AdjustmentReasonResource($adjustmentReason);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AdjustmentReason $adjustmentReason = null): array
    {
        $unique = fn (string $table) => Rule::unique($table)->where('customer_id', app(CurrentCustomer::class)->id())->ignore($adjustmentReason);

        return $request->validate([
            'code' => ['required', 'string', 'max:30', $unique('adjustment_reasons')],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'This code is already in use.',
        ]);
    }
}
