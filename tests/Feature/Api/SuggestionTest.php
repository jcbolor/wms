<?php

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\Warehouse;

it('suggests values already used in this company only', function () {
    $user = userWithPermissions([Permission::StockView]);
    asCustomer($user->customer, function () {
        $warehouse = Warehouse::factory()->create();
        Location::factory()->for($warehouse)->create(['code' => 'X-1', 'zone' => 'Mezzanine']);
        Location::factory()->for($warehouse)->create(['code' => 'X-2', 'zone' => 'Mezzanine']);
        Location::factory()->for($warehouse)->create(['code' => 'X-3', 'zone' => 'Cold room']);
    });
    asCustomer(Customer::factory()->create(), fn () => Location::factory()->for(Warehouse::factory()->create())->create(['zone' => 'Mezzanine annex']));

    $this->actingAs($user)->getJson('/api/suggestions/zone?q=mez')
        ->assertOk()
        ->assertExactJson(['data' => ['Mezzanine']]);
});

it('suggests by the start of a value or of any word in it, not the middle of a word', function () {
    $user = userWithPermissions([Permission::StockView]);
    asCustomer($user->customer, function () {
        $warehouse = Warehouse::factory()->create();
        Location::factory()->for($warehouse)->create(['code' => 'X-1', 'zone' => 'Mezzanine']);
        Location::factory()->for($warehouse)->create(['code' => 'X-3', 'zone' => 'Cold room']);
        Location::factory()->for($warehouse)->create(['code' => 'X-4', 'zone' => '100%_dry']);
    });
    $suggested = fn (string $term) => $this->actingAs($user)->getJson('/api/suggestions/zone?q='.urlencode($term))->assertOk()->json('data');

    expect($suggested('room'))->toBe(['Cold room'])
        ->and($suggested('cold ro'))->toBe(['Cold room'])
        ->and($suggested('old'))->toBe([])
        ->and($suggested('zzan'))->toBe([])
        ->and($suggested('%'))->toBe([])
        ->and($suggested('100%'))->toBe(['100%_dry']);
});

it('returns 404 for a field that is not suggestible', function () {
    $this->actingAs(userWithPermissions([Permission::StockView]))->getJson('/api/suggestions/password')->assertNotFound();
});

it('lets settings managers add and edit suppliers, and everyone list them', function () {
    $admin = userWithPermissions([Permission::SettingsManage]);
    $reader = userWithPermissions([Permission::ReceivingPerform], $admin->customer);

    $id = $this->actingAs($admin)->postJson('/api/suppliers', ['code' => 'RPA', 'name' => 'Rudy Project Asia'])->assertCreated()->json('data.id');
    $this->putJson("/api/suppliers/{$id}", ['code' => 'RPA', 'name' => 'Rudy Project Asia', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->postJson('/api/suppliers', ['code' => 'RPA', 'name' => 'Duplicate'])->assertUnprocessable()->assertJsonValidationErrors('code');

    $this->actingAs($reader)->getJson('/api/suppliers')->assertOk()->assertJsonPath('data.0.code', 'RPA');
    $this->postJson('/api/suppliers', ['code' => 'NEW', 'name' => 'Not allowed'])->assertForbidden();
    expect(asCustomer($admin->customer, fn () => Supplier::query()->count()))->toBe(1);
});
