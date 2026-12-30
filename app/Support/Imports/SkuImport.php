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
     * What the whole file says, worked out once instead of once per row.
     *
     * @var array{codes: array<string, int>, barcodes: array<string, int>, skus: array<string, int>, owners: array<string, list<int>>}|null
     */
    private ?array $file = null;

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

        $file = $this->file($rows);
        $code = (string) ($row['sku_code'] ?? '');

        if (($file['codes'][$code] ?? 0) > 1) {
            $validator->errors()->add('sku_code', 'This SKU appears more than once in the file.');
        }

        $skuId = $file['skus'][mb_strtolower($code)] ?? null;
        foreach (['base_barcode', 'pack_barcode'] as $column) {
            $barcode = (string) ($row[$column] ?? '');
            if ($barcode === '') {
                continue;
            }

            $usedElsewhere = array_diff($file['owners'][mb_strtolower($barcode)] ?? [], [$skuId]) !== [];
            $inFileTwice = ($file['barcodes'][$barcode] ?? 0) > 1;

            if ($usedElsewhere || $inFileTwice) {
                $validator->errors()->add($column, 'This barcode already belongs to another SKU.');
            }
        }
    }

    /**
     * How often each SKU code and barcode appears in the file, and which existing SKUs already
     * hold those codes and barcodes: a few queries for the whole file.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{codes: array<string, int>, barcodes: array<string, int>, skus: array<string, int>, owners: array<string, list<int>>}
     */
    private function file(array $rows): array
    {
        if ($this->file !== null) {
            return $this->file;
        }

        $codes = [];
        $barcodes = [];
        foreach ($rows as $row) {
            $code = (string) ($row['sku_code'] ?? '');
            $codes[$code] = ($codes[$code] ?? 0) + 1;

            // A row counts once for a barcode, even when it gives it for both units.
            foreach (array_unique(array_filter([(string) ($row['base_barcode'] ?? ''), (string) ($row['pack_barcode'] ?? '')], fn (string $barcode) => $barcode !== '')) as $barcode) {
                $barcodes[$barcode] = ($barcodes[$barcode] ?? 0) + 1;
            }
        }

        $skus = [];
        foreach (array_chunk(array_map('strval', array_keys($codes)), 1000) as $chunk) {
            foreach (Sku::query()->whereIn('code', $chunk)->pluck('id', 'code') as $code => $id) {
                $skus[mb_strtolower((string) $code)] = (int) $id;
            }
        }

        $owners = [];
        foreach (array_chunk(array_map('strval', array_keys($barcodes)), 1000) as $chunk) {
            foreach (SkuUnit::query()->whereIn('barcode', $chunk)->get(['barcode', 'sku_id']) as $unit) {
                $owners[mb_strtolower((string) $unit->barcode)][] = (int) $unit->sku_id;
            }
        }

        return $this->file = ['codes' => $codes, 'barcodes' => $barcodes, 'skus' => $skus, 'owners' => $owners];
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
