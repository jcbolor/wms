<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Resources\SkuResource;
use App\Models\Sku;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Active SKUs matching a code, product name or barcode, for pickers in forms.
 */
class SkuLookupController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $term = '%'.addcslashes($data['search'] ?? '', '\\%_').'%';

        return SkuResource::collection(
            Sku::query()
                ->where('is_active', true)
                ->with(['product', 'baseUnit', 'units.unit'])
                ->when($data['search'] ?? null, fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('code', $term)
                    ->orWhereHas('product', fn ($query) => $query->whereLike('name', $term))
                    ->orWhereHas('units', fn ($query) => $query->whereLike('barcode', $term))))
                ->orderBy('code')
                ->limit(30)
                ->get(),
        );
    }
}
