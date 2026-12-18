<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LocationResource;
use App\Http\Resources\SkuResource;
use App\Models\Location;
use App\Models\Sku;
use App\Models\SkuUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resolves whatever a handheld scanned: a pack barcode, a SKU code or a bin code.
 */
class ScanController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'warehouse_id' => ['nullable', 'integer'],
        ]);
        $code = trim($data['code']);

        $unit = SkuUnit::query()->where('barcode', $code)->with(['sku.product', 'sku.baseUnit', 'sku.units.unit', 'unit'])->first();
        if ($unit) {
            return response()->json(['data' => [
                'type' => 'sku',
                'sku' => new SkuResource($unit->sku),
                'unit' => $unit->unit->code,
                'factor' => $unit->factor,
            ]]);
        }

        $sku = Sku::query()->where('code', $code)->with(['product', 'baseUnit', 'units.unit'])->first();
        if ($sku) {
            return response()->json(['data' => ['type' => 'sku', 'sku' => new SkuResource($sku), 'unit' => $sku->baseUnit->code, 'factor' => '1.0000']]);
        }

        $location = Location::query()
            ->where('code', $code)
            ->when($data['warehouse_id'] ?? null, fn ($query, int $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->first();
        if ($location) {
            return response()->json(['data' => ['type' => 'location', 'location' => new LocationResource($location)]]);
        }

        return response()->json(['message' => "Nothing matches “{$code}”."], 404);
    }
}
