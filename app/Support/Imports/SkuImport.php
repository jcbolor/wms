<?php

namespace App\Support\Imports;

use App\Models\Product;
use App\Models\Sku;
use App\Models\SkuUnit;
use App\Models\UnitOfMeasure;
use Illuminate\Validation\Validator;

/**
 * Products and SKUs with their base unit and one optional pack level (e.g. carton of 12).
 * Rows with an existing product or SKU code update it.
 */
class SkuImport implements ImportDefinition
{
    /** @var array<string, int>|null */
    private ?array $units = null;

    /**
     * Unit ids by code, loaded on first use.
     *
     * @return array<string, int>
     */
    private function units(): array
    {
        return $this->units ??= UnitOfMeasure::query()->pluck('id', 'code')->all();
    }

    public function headings(): array
    {
        return ['product_code', 'product_name', 'description', 'brand', 'category', 'sku_code', 'color', 'size', 'base_unit', 'base_barcode', 'pack_unit', 'pack_factor', 'pack_barcode', 'min_quantity'];
    }

    public function rules(): array
    {
        return [
            'product_code' => ['required', 'max:50'],
            'product_name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'sku_code' => ['required', 'max:60'],
            'color' => ['nullable', 'max:60'],
            'size' => ['nullable', 'max:30'],
            'base_unit' => ['required', 'string'],
            'base_barcode' => ['nullable', 'max:64'],
            'pack_unit' => ['nullable', 'string', 'required_with:pack_factor'],
            'pack_factor' => ['nullable', 'numeric', 'gt:1', 'required_with:pack_unit'],
            'pack_barcode' => ['nullable', 'max:64'],
            'min_quantity' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function check(Validator $validator, array $row, array $rows): void
    {
        foreach (['base_unit', 'pack_unit'] as $column) {
            if (filled($row[$column] ?? null) && ! isset($this->units()[strtoupper((string) $row[$column])])) {
                $validator->errors()->add($column, 'No unit of measure has this code.');
            }
        }

        if (collect($rows)->where('sku_code', $row['sku_code'] ?? null)->count() > 1) {
            $validator->errors()->add('sku_code', 'This SKU appears more than once in the file.');
        }

        $sku = Sku::query()->where('code', (string) ($row['sku_code'] ?? ''))->first();
        foreach (['base_barcode', 'pack_barcode'] as $column) {
            $barcode = (string) ($row[$column] ?? '');
            if ($barcode === '') {
                continue;
            }

            $usedElsewhere = SkuUnit::query()->where('barcode', $barcode)->when($sku, fn ($query) => $query->where('sku_id', '!=', $sku->id))->exists();
            $inFileTwice = collect($rows)->filter(fn ($other) => in_array($barcode, [(string) ($other['base_barcode'] ?? ''), (string) ($other['pack_barcode'] ?? '')], true))->count() > 1;

            if ($usedElsewhere || $inFileTwice) {
                $validator->errors()->add($column, 'This barcode already belongs to another SKU.');
            }
        }
    }

    public function import(array $rows): void
    {
        foreach ($rows as $row) {
            $product = Product::query()->updateOrCreate(
                ['code' => (string) $row['product_code']],
                ['name' => $row['product_name'], 'description' => $row['description'], 'brand' => $row['brand'] ?? null, 'category' => $row['category'] ?? null],
            );

            $baseUnitId = $this->units()[strtoupper((string) $row['base_unit'])];
            $sku = Sku::query()->where('code', (string) $row['sku_code'])->first() ?? new Sku(['code' => (string) $row['sku_code']]);
            $sku->forceFill(['product_id' => $product->id])->fill([
                'color' => $row['color'] ?? null,
                'size' => isset($row['size']) ? (string) $row['size'] : null,
                'base_uom_id' => $baseUnitId,
            ]);
            // Files made from an older template have no min_quantity column: keep what is set.
            if (array_key_exists('min_quantity', $row)) {
                $sku->min_quantity = filled($row['min_quantity']) ? $row['min_quantity'] : null;
            }
            $sku->save();

            $sku->units()->updateOrCreate(['uom_id' => $baseUnitId], ['factor' => 1, 'barcode' => filled($row['base_barcode'] ?? null) ? (string) $row['base_barcode'] : null]);

            if (filled($row['pack_unit'] ?? null)) {
                $sku->units()->updateOrCreate(
                    ['uom_id' => $this->units()[strtoupper((string) $row['pack_unit'])]],
                    ['factor' => $row['pack_factor'], 'barcode' => filled($row['pack_barcode'] ?? null) ? (string) $row['pack_barcode'] : null],
                );
            }
        }
    }
}
