<?php

use App\Models\Location;
use App\Models\Sku;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;

beforeEach(function () {
    $this->user = userWithPermissions([]);
});

it('resolves a carton barcode to its SKU and factor', function () {
    asCustomer($this->user->customer, function () {
        $sku = Sku::factory()->create(['code' => 'EYE-BLK']);
        $sku->units()->create(['uom_id' => UnitOfMeasure::factory()->create(['code' => 'CTN'])->id, 'factor' => 12, 'barcode' => '0480009']);
    });

    $this->actingAs($this->user)->getJson('/api/scan?code=0480009')
        ->assertOk()
        ->assertJsonPath('data.type', 'sku')
        ->assertJsonPath('data.sku.code', 'EYE-BLK')
        ->assertJsonPath('data.unit', 'CTN')
        ->assertJsonPath('data.factor', '12.0000');
});

it('resolves a bin code to the location', function () {
    asCustomer($this->user->customer, fn () => Location::factory()->for(Warehouse::factory())->create(['code' => 'A-01-01']));

    $this->actingAs($this->user)->getJson('/api/scan?code=A-01-01')
        ->assertOk()
        ->assertJsonPath('data.type', 'location')
        ->assertJsonPath('data.location.code', 'A-01-01');
});

it('returns 404 for another customer\'s barcode', function () {
    $other = userWithPermissions([]);
    asCustomer($other->customer, fn () => Sku::factory()->create()->units()->update(['barcode' => '0480010']));

    $this->actingAs($this->user)->getJson('/api/scan?code=0480010')->assertNotFound();
});
