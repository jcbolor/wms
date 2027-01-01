<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\Sku;
use App\Models\SkuUnit;
use App\Support\Search\WordSearch;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Products with their SKUs. The search matches the start of a product or SKU code, name, brand
     * or barcode, or the start of any word in a code, name or brand, as the top bar's search does.
     */
    public function index(Request $request, WordSearch $wordSearch): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $products = Product::query()
            ->with(['skus.baseUnit', 'skus.units.unit', 'skus.product'])
            ->when($filters['search'] ?? null, function ($query, string $search) use ($wordSearch) {
                // One lookup per field, so each can use its index.
                $term = $wordSearch->startingWith($search);
                $words = $wordSearch->words($search);
                $query->whereIn('id', Product::query()->select('id')->whereLike('code', $term)
                    ->union(Product::query()->select('id')->whereLike('name', $term))
                    ->union($wordSearch->whereWordsStart(Product::query()->select('id'), ['name'], $words))
                    ->union(Product::query()->select('id')->whereLike('brand', $term))
                    ->union($wordSearch->whereWordsStart(Product::query()->select('id'), ['code'], $words))
                    ->union($wordSearch->whereWordsStart(Product::query()->select('id'), ['brand'], $words))
                    ->union(Sku::query()->select('product_id')->whereLike('code', $term))
                    ->union($wordSearch->whereWordsStart(Sku::query()->select('product_id'), ['code'], $words))
                    ->union(Sku::query()->select('product_id')->whereIn('id', SkuUnit::query()->select('sku_id')->whereLike('barcode', $term))));
            })
            ->orderBy('code')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function store(Request $request): JsonResponse
    {
        $product = Product::create($this->validated($request));

        return (new ProductResource($product->load('skus')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Product $product): ProductResource
    {
        $product->update($this->validated($request, $product));

        return new ProductResource($product->load(['skus.baseUnit', 'skus.units.unit', 'skus.product']));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('products')->where('customer_id', app(CurrentCustomer::class)->id())->ignore($product)],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'Another product already uses this code.',
            'description.required' => 'Enter a description.',
        ]);
    }
}
