<?php

use App\Enums\Permission;
use App\Models\Product;
use App\Models\Sku;
use App\Models\UnitOfMeasure;
use App\Support\Exports\ArrayExport;
use App\Support\Imports\SkuImport;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/**
 * @param  list<list<mixed>>  $rows
 */
function skuSheet(array $rows): UploadedFile
{
    $headings = (new SkuImport)->headings();

    return UploadedFile::fake()->createWithContent('skus.xlsx', Excel::raw(new ArrayExport($headings, $rows), ExcelType::XLSX));
}

beforeEach(function () {
    $this->importer = userWithPermissions([Permission::ImportsRun]);
    asCustomer($this->importer->customer, function () {
        UnitOfMeasure::factory()->create(['code' => 'PC']);
        UnitOfMeasure::factory()->create(['code' => 'CTN']);
    });
});

it('reports every bad row with its spreadsheet row number and saves nothing', function () {
    $file = skuSheet([
        ['P1', 'Sunglasses', 'Sport sunglasses', 'Brand', 'Eyewear', 'S1', 'Black', '', 'PC', '0480001', 'CTN', 12, '0480002'],
        ['P1', 'Sunglasses', 'Sport sunglasses', 'Brand', 'Eyewear', 'S2', 'White', '', 'XX', '', '', '', ''],
    ]);

    $this->actingAs($this->importer)->post('/api/imports/skus', ['file' => $file, 'commit' => true], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.committed', false)
        ->assertJsonPath('data.errors.0.row', 3)
        ->assertJsonPath('data.errors.0.messages.0', 'No unit of measure has this code.');

    expect(asCustomer($this->importer->customer, fn () => Sku::query()->count()))->toBe(0);
});

it('imports products, SKUs and pack levels when every row passes', function () {
    $file = skuSheet([
        ['P1', 'Sunglasses', 'Sport sunglasses', 'Brand', 'Eyewear', 'S1', 'Black', '', 'PC', '0480001', 'CTN', 12, '0480002'],
        ['P1', 'Sunglasses', 'Sport sunglasses', 'Brand', 'Eyewear', 'S2', 'White', '', 'PC', '0480003', '', '', ''],
    ]);

    $this->actingAs($this->importer)->post('/api/imports/skus', ['file' => $file, 'commit' => true], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.committed', true)
        ->assertJsonPath('data.valid', 2);

    asCustomer($this->importer->customer, function () {
        expect(Product::query()->count())->toBe(1)
            ->and(Sku::query()->where('code', 'S1')->firstOrFail()->units()->pluck('barcode')->all())->toBe(['0480001', '0480002']);
    });
});

it('flags a SKU that appears twice in the file', function () {
    $file = skuSheet([
        ['P1', 'Sunglasses', 'Sport sunglasses', '', '', 'S1', '', '', 'PC', '', '', '', ''],
        ['P1', 'Sunglasses', 'Sport sunglasses', '', '', 'S1', '', '', 'PC', '', '', '', ''],
    ]);

    $this->actingAs($this->importer)->post('/api/imports/skus', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonCount(2, 'data.errors');
});

it('returns 404 for an unknown import type', function () {
    $this->actingAs($this->importer)->getJson('/api/imports/unknown/template')->assertNotFound();
});

it('requires a description for every product row', function () {
    $file = skuSheet([
        ['P1', 'Sunglasses', '', 'Brand', 'Eyewear', 'S1', 'Black', '', 'PC', '', '', '', ''],
    ]);

    $this->actingAs($this->importer)->post('/api/imports/skus', ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.errors.0.row', 2)
        ->assertJsonPath('data.errors.0.messages.0', 'The description field is required.');
});

it('sets the low-stock minimum from the file, and keeps it when an older template has no such column', function () {
    $this->actingAs($this->importer)->post('/api/imports/skus', ['file' => skuSheet([
        ['P1', 'Sunglasses', 'Sport sunglasses', 'Brand', 'Eyewear', 'S1', 'Black', '', 'PC', '', '', '', '', 10],
    ]), 'commit' => true], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.committed', true);

    $oldTemplate = array_slice((new SkuImport)->headings(), 0, -1);
    $file = UploadedFile::fake()->createWithContent('skus.xlsx', Excel::raw(new ArrayExport($oldTemplate, [
        ['P1', 'Sunglasses', 'Sport sunglasses', 'Brand', 'Eyewear', 'S1', 'Black', 'L', 'PC', '', '', '', ''],
    ]), ExcelType::XLSX));
    $this->actingAs($this->importer)->post('/api/imports/skus', ['file' => $file, 'commit' => true], ['Accept' => 'application/json'])->assertOk();

    $sku = asCustomer($this->importer->customer, fn () => Sku::query()->where('code', 'S1')->sole());
    expect($sku->min_quantity)->toBe('10.0000')->and($sku->size)->toBe('L');
});
