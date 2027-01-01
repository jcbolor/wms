<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Resources\SkuResource;
use App\Models\Product;
use App\Models\Sku;
use App\Models\SkuUnit;
use App\Support\Search\WordSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Active SKUs for pickers in forms. The search matches the start of a SKU code, product name
 * or barcode, or the start of any word in the code or name, as the top bar's search does.
 */
class SkuLookupController extends Controller
{
    public function __invoke(Request $request, WordSearch $wordSearch): AnonymousResourceCollection
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return SkuResource::collection(
            Sku::query()
                ->where('is_active', true)
                ->with(['product', 'baseUnit', 'units.unit'])
                ->when($data['search'] ?? null, function ($query, string $search) use ($wordSearch) {
                    // One lookup per field, so each can use its index.
                    $term = $wordSearch->startingWith($search);
                    $words = $wordSearch->words($search);
                    $query->whereIn('id', Sku::query()->select('id')->whereLike('code', $term)
                        ->union($wordSearch->whereWordsStart(Sku::query()->select('id'), ['code'], $words))
                        ->union(Sku::query()->select('id')->whereIn('product_id', Product::query()->select('id')->whereLike('name', $term)))
                        ->union(Sku::query()->select('id')->whereIn('product_id', $wordSearch->whereWordsStart(Product::query()->select('id'), ['name'], $words)))
                        ->union(SkuUnit::query()->select('sku_id')->whereLike('barcode', $term)));
                })
                ->orderBy('code')
                ->limit(30)
                ->get(),
        );
    }
}
