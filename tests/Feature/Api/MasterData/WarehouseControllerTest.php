<?php

use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Warehouse;

it('creates a warehouse with its dock, packing area and virtual locations', function () {
    $manager = userWithPermissions([Permission::MasterDataManage]);

    $id = $this->actingAs($manager)->postJson('/api/warehouses', ['code' => 'WH1', 'name' => 'Main'])
        ->assertCreated()->json('data.id');

    $kinds = asCustomer($manager->customer, fn () => Location::query()->where('warehouse_id', $id)->pluck('kind')->map->value->sort()->values()->all());

    expect($kinds)->toBe(['adjustment', 'dispatched', 'dock', 'staging', 'supplier']);
});

it('refuses a duplicate warehouse code within the customer', function () {
    $manager = userWithPermissions([Permission::MasterDataManage]);
    asCustomer($manager->customer, fn () => Warehouse::factory()->create(['code' => 'WH1']));

    $this->actingAs($manager)->postJson('/api/warehouses', ['code' => 'WH1', 'name' => 'Again'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('returns 403 when a viewer tries to add a warehouse', function () {
    $this->actingAs(userWithPermissions([Permission::MasterDataView]))
        ->postJson('/api/warehouses', ['code' => 'WH1', 'name' => 'Main'])
        ->assertForbidden();
});

it('lists a warehouse\'s physical locations, leaving out virtual ones', function () {
    $viewer = userWithPermissions([Permission::MasterDataView]);
    $warehouse = asCustomer($viewer->customer, function () {
        $warehouse = Warehouse::factory()->create();
        Location::factory()->for($warehouse)->create(['code' => 'A-01-01']);

        return $warehouse;
    });

    $codes = $this->actingAs($viewer)->getJson("/api/warehouses/{$warehouse->id}/locations")->assertOk()->json('data.*.code');

    expect($codes)->toEqualCanonicalizing(['A-01-01', 'DOCK', 'STAGING']);
});

it('searches bins by the start of the code or of a part of it, in the order typed, and zones by word', function () {
    $viewer = userWithPermissions([Permission::MasterDataView]);
    $warehouse = asCustomer($viewer->customer, function () {
        $warehouse = Warehouse::factory()->create();
        Location::factory()->for($warehouse)->create(['code' => 'A-01-02', 'zone' => 'Cold room']);
        Location::factory()->for($warehouse)->create(['code' => 'B-12-01', 'zone' => 'Mezzanine']);

        return $warehouse;
    });
    $found = fn (string $term) => $this->actingAs($viewer)->getJson("/api/warehouses/{$warehouse->id}/locations?search=".urlencode($term))->assertOk()->json('data.*.code');

    expect($found('a-01'))->toBe(['A-01-02'])
        ->and($found('12'))->toBe(['B-12-01'])
        ->and($found('room'))->toBe(['A-01-02'])
        ->and($found('mezz'))->toBe(['B-12-01'])
        ->and($found('01'))->toBe(['A-01-02', 'B-12-01'])
        ->and($found('01-02'))->toBe(['A-01-02'])
        ->and($found('a-02-01'))->toBe([])
        ->and($found('zzan'))->toBe([])
        ->and($found('2-0'))->toBe([]);
});

it('returns 404 for another customer\'s warehouse', function () {
    $warehouse = asCustomer(Customer::factory()->create(), fn () => Warehouse::factory()->create());

    $this->actingAs(userWithPermissions([Permission::MasterDataView]))
        ->getJson("/api/warehouses/{$warehouse->id}/locations")
        ->assertNotFound();
});

it('does not let anyone edit a virtual location', function () {
    $manager = userWithPermissions([Permission::MasterDataManage]);
    $supplier = asCustomer($manager->customer, fn () => Warehouse::factory()->create()->locationOfKind(LocationKind::Supplier));

    $this->actingAs($manager)->putJson("/api/locations/{$supplier->id}", ['code' => 'X', 'kind' => 'bin'])
        ->assertUnprocessable()->assertJsonValidationErrors('location');
});

it('refuses a duplicate location code in the same warehouse', function () {
    $manager = userWithPermissions([Permission::MasterDataManage]);
    $warehouse = asCustomer($manager->customer, function () {
        $warehouse = Warehouse::factory()->create();
        Location::factory()->for($warehouse)->create(['code' => 'A-01-01']);

        return $warehouse;
    });

    $this->actingAs($manager)->postJson("/api/warehouses/{$warehouse->id}/locations", ['code' => 'A-01-01', 'kind' => 'bin'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => 'This warehouse already has a location with this code.']);
});
