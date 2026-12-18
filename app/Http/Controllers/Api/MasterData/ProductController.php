<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Products with their SKUs; the search matches product and SKU codes, names and barcodes.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $products = Product::query()
            ->with(['skus.baseUnit', 'skus.units.unit', 'skus.product'])
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $term = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn ($query) => $query
                    ->whereLike('code', $term)
                    ->orWhereLike('name', $term)
                    ->orWhereLike('brand', $term)
                    ->orWhereHas('skus', fn ($query) => $query->whereLike('code', $term)
                        ->orWhereHas('units', fn ($query) => $query->whereLike('barcode', $term))));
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
