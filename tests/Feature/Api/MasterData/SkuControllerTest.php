<?php

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sku;
use App\Models\SkuUnit;
use App\Models\UnitOfMeasure;

beforeEach(function () {
    $this->manager = userWithPermissions([Permission::MasterDataManage]);
    [$this->product, $this->piece, $this->carton] = asCustomer($this->manager->customer, fn () => [
        Product::factory()->create(),
        UnitOfMeasure::factory()->create(['code' => 'PC']),
        UnitOfMeasure::factory()->create(['code' => 'CTN']),
    ]);
});

it('creates a SKU with its pack levels and barcodes', function () {
    $this->actingAs($this->manager)->postJson("/api/products/{$this->product->id}/skus", [
        'code' => 'EYE-BLK',
        'base_uom_id' => $this->piece->id,
        'units' => [
            ['uom_id' => $this->piece->id, 'factor' => 1, 'barcode' => '0480000000017'],
            ['uom_id' => $this->carton->id, 'factor' => 12, 'barcode' => '0480000000024'],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.units.0.barcode', '0480000000017')
        ->assertJsonPath('data.units.1.factor', '12.0000');
});

it('requires the base unit with a factor of 1', function () {
    $this->actingAs($this->manager)->postJson("/api/products/{$this->product->id}/skus", [
        'code' => 'EYE-BLK',
        'base_uom_id' => $this->piece->id,
        'units' => [['uom_id' => $this->carton->id, 'factor' => 12]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['units' => 'Include the base unit with a factor of 1.']);
});

it('refuses a barcode another SKU already uses', function () {
    asCustomer($this->manager->customer, function () {
        $other = Sku::factory()->for($this->product)->create(['base_uom_id' => $this->piece->id]);
        SkuUnit::query()->where('sku_id', $other->id)->update(['barcode' => '0480000000017']);
    });

    $this->actingAs($this->manager)->postJson("/api/products/{$this->product->id}/skus", [
        'code' => 'EYE-BLK',
        'base_uom_id' => $this->piece->id,
        'units' => [['uom_id' => $this->piece->id, 'factor' => 1, 'barcode' => '0480000000017']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['units.0.barcode' => 'This barcode already belongs to another SKU.']);
});

it('refuses a unit of measure from another customer', function () {
    $foreignUnit = asCustomer(Customer::factory()->create(), fn () => UnitOfMeasure::factory()->create());

    $this->actingAs($this->manager)->postJson("/api/products/{$this->product->id}/skus", [
        'code' => 'EYE-BLK',
        'base_uom_id' => $foreignUnit->id,
        'units' => [['uom_id' => $foreignUnit->id, 'factor' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('base_uom_id');
});
