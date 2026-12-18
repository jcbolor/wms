<?php

namespace App\Http\Controllers\Api\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The customer's stores and concessions that stock requests are delivered to.
 */
class RetailStoreController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return StoreResource::collection(Store::query()->orderBy('code')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $store = Store::create($this->validated($request));

        return (new StoreResource($store))->response()->setStatusCode(201);
    }

    public function update(Request $request, Store $store): StoreResource
    {
        $store->update($this->validated($request, $store));

        return new StoreResource($store);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Store $store = null): array
    {
        $unique = fn (string $table) => Rule::unique($table)->where('customer_id', app(CurrentCustomer::class)->id())->ignore($store);

        return $request->validate([
            'code' => ['required', 'string', 'max:20', $unique('stores')],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'This code is already in use.',
        ]);
    }
}
