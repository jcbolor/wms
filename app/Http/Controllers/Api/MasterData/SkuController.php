<?php

namespace App\Http\Controllers\Api\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Resources\SkuResource;
use App\Models\Product;
use App\Models\Sku;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SkuController extends Controller
{
    public function store(Request $request, Product $product): JsonResponse
    {
        $data = $this->validated($request);

        $sku = DB::transaction(function () use ($product, $data): Sku {
            $sku = $product->skus()->create(collect($data)->except('units')->all());
            $sku->units()->createMany($data['units']);

            return $sku;
        });

        return (new SkuResource($sku->load(['baseUnit', 'units.unit', 'product'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, Sku $sku): SkuResource
    {
        $data = $this->validated($request, $sku);

        DB::transaction(function () use ($sku, $data): void {
            $sku->update(collect($data)->except('units')->all());

            $keep = collect($data['units'])->pluck('uom_id');
            $sku->units()->whereNotIn('uom_id', $keep)->delete();
            foreach ($data['units'] as $unit) {
                $sku->units()->updateOrCreate(['uom_id' => $unit['uom_id']], $unit);
            }
        });

        return new SkuResource($sku->load(['baseUnit', 'units.unit', 'product']));
    }

    /**
     * A SKU needs at least its base unit (factor 1); other pack levels convert to it.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Sku $sku = null): array
    {
        $customerId = app(CurrentCustomer::class)->id();
        $customerUnit = Rule::exists('units_of_measure', 'id')->where('customer_id', $customerId);

        $rules = [
            'code' => ['required', 'string', 'max:60', Rule::unique('skus')->where('customer_id', $customerId)->ignore($sku)],
            'color' => ['nullable', 'string', 'max:60'],
            'size' => ['nullable', 'string', 'max:30'],
            'base_uom_id' => ['required', 'integer', $customerUnit],
            'track_lot' => ['boolean'],
            'track_expiry' => ['boolean'],
            'min_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'is_active' => ['boolean'],
            'units' => ['required', 'array', 'min:1', 'max:6'],
            'units.*.uom_id' => ['required', 'integer', 'distinct', $customerUnit],
            'units.*.factor' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'units.*.barcode' => [
                'nullable', 'string', 'max:64', 'distinct',
                Rule::unique('sku_units', 'barcode')->where('customer_id', $customerId)->where(fn ($query) => $sku ? $query->where('sku_id', '!=', $sku->id) : $query),
            ],
        ];

        $messages = [
            'code.unique' => 'Another SKU already uses this code.',
            'units.*.barcode.unique' => 'This barcode already belongs to another SKU.',
            'units.*.barcode.distinct' => 'Each pack level needs its own barcode.',
        ];

        return ValidatorFactory::make($request->all(), $rules, $messages)
            ->after(function (Validator $validator) use ($request): void {
                $base = collect($request->input('units', []))->firstWhere('uom_id', $request->input('base_uom_id'));

                if (! $base || (float) $base['factor'] !== 1.0) {
                    $validator->errors()->add('units', 'Include the base unit with a factor of 1.');
                }
            })
            ->validate();
    }
}
