<?php

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sku;

it('requires a description for a new product', function () {
    $manager = userWithPermissions([Permission::MasterDataManage]);

    $this->actingAs($manager)->postJson('/api/products', ['code' => 'P-NEW', 'name' => 'New product'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['description' => 'Enter a description.']);

    $this->postJson('/api/products', ['code' => 'P-NEW', 'name' => 'New product', 'description' => 'Polarised sport sunglasses'])
        ->assertCreated()
        ->assertJsonPath('data.description', 'Polarised sport sunglasses');
});

it('searches by the start of a code, name, brand or barcode, or of any word in a code, name or brand', function () {
    $viewer = userWithPermissions([Permission::MasterDataView]);
    asCustomer($viewer->customer, function () {
        $helmet = Product::factory()->create(['code' => 'SMP-HLM-01', 'name' => 'Sample cycling helmet', 'brand' => 'Rudy Project']);
        Sku::factory()->for($helmet)->create(['code' => 'SMP-HLM-01-BLK-L'])->units()->first()->update(['barcode' => '4800123456789']);
        Product::factory()->create(['code' => 'SMP-EYE-01', 'name' => 'Sample sport sunglasses', 'brand' => 'Bright Optics']);
    });
    asCustomer(Customer::factory()->create(), fn () => Product::factory()->create(['code' => 'OTHER-1', 'name' => 'Sample helmet', 'brand' => 'Rudy Project']));
    $found = fn (string $term) => $this->actingAs($viewer)->getJson('/api/products?search='.urlencode($term))->assertOk()->json('data.*.code');

    expect($found('smp'))->toBe(['SMP-EYE-01', 'SMP-HLM-01'])
        ->and($found('helmet'))->toBe(['SMP-HLM-01'])
        ->and($found('cycling sample'))->toBe(['SMP-HLM-01'])
        ->and($found('eye'))->toBe(['SMP-EYE-01'])
        ->and($found('project'))->toBe(['SMP-HLM-01'])
        ->and($found('bright'))->toBe(['SMP-EYE-01'])
        ->and($found('blk'))->toBe(['SMP-HLM-01'])
        ->and($found('smp-hlm-01-blk-l'))->toBe(['SMP-HLM-01'])
        ->and($found('48001234'))->toBe(['SMP-HLM-01'])
        ->and($found('elmet'))->toBe([])
        ->and($found('23456789'))->toBe([])
        ->and($found('%'))->toBe([]);
});
