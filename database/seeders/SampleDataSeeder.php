<?php

namespace Database\Seeders;

use App\Models\AdjustmentReason;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Seeder;

/**
 * Sample data for local development only: units, reasons, one warehouse with bins,
 * two stores and a few sample SKUs. Real master data comes from the XLSX imports.
 */
class SampleDataSeeder extends Seeder
{
    public function run(Customer $customer): void
    {
        app(CurrentCustomer::class)->runAs($customer->id, function (): void {
            if (Warehouse::query()->exists()) {
                return;
            }

            $units = collect([['PC', 'Piece'], ['BOX', 'Box'], ['CTN', 'Carton']])
                ->mapWithKeys(fn (array $unit) => [$unit[0] => UnitOfMeasure::create(['code' => $unit[0], 'name' => $unit[1]])]);

            foreach ([['DMG', 'Damaged in the warehouse'], ['LOST', 'Lost or missing'], ['FOUND', 'Found stock'], ['DATA', 'Data entry correction']] as [$code, $name]) {
                AdjustmentReason::create(['code' => $code, 'name' => $name]);
            }

            $warehouse = Warehouse::create(['code' => 'WH1', 'name' => 'Main warehouse']);
            foreach (['A', 'B'] as $zone) {
                foreach (range(1, 3) as $shelf) {
                    foreach (range(1, 4) as $layer) {
                        $warehouse->locations()->create(['code' => sprintf('%s-%02d-%02d', $zone, $shelf, $layer), 'zone' => $zone, 'kind' => 'bin']);
                    }
                }
            }

            Store::create(['code' => 'ST-001', 'name' => 'Sample store, Makati']);
            Store::create(['code' => 'ST-002', 'name' => 'Sample store, BGC']);

            $samples = [
                ['SMP-EYE-01', 'Sample sport sunglasses', 'Eyewear', [['SMP-EYE-01-BLK', 'Black', null], ['SMP-EYE-01-WHT', 'White', null]]],
                ['SMP-HLM-01', 'Sample cycling helmet', 'Helmets', [['SMP-HLM-01-BLK-M', 'Black', 'M'], ['SMP-HLM-01-BLK-L', 'Black', 'L']]],
            ];
            foreach ($samples as [$code, $name, $category, $skus]) {
                $product = Product::create(['code' => $code, 'name' => $name, 'description' => "{$name} for testing", 'brand' => 'Sample brand', 'category' => $category]);
                foreach ($skus as $index => [$skuCode, $color, $size]) {
                    $sku = $product->skus()->create(['code' => $skuCode, 'color' => $color, 'size' => $size, 'base_uom_id' => $units['PC']->id]);
                    $sku->units()->create(['uom_id' => $units['PC']->id, 'factor' => 1, 'barcode' => sprintf('480000%07d', crc32($skuCode) % 10000000)]);
                    $sku->units()->create(['uom_id' => $units['CTN']->id, 'factor' => 12, 'barcode' => sprintf('480100%07d', crc32($skuCode) % 10000000)]);
                }
            }
        });
    }
}
