<?php

use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Models\StockBalance;

beforeEach(function () {
    $this->staff = userWithPermissions([Permission::PutawayPerform]);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->staff->customer);
    $this->dock = asCustomer($this->staff->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Dock));
    stockUp($this->staff, $this->dock, $this->sku, '10');
});

it('lists stock waiting on the dock', function () {
    $this->actingAs($this->staff)->getJson("/api/putaway?warehouse_id={$this->warehouse->id}")
        ->assertOk()
        ->assertJsonPath('data.0.sku_code', $this->sku->code)
        ->assertJsonPath('data.0.quantity', '10.0000');
});

it('moves stock from the dock into a scanned bin', function () {
    $this->actingAs($this->staff)->postJson('/api/putaway', [
        'from_location_id' => $this->dock->id,
        'to_location_id' => $this->bin->id,
        'sku_id' => $this->sku->id,
        'quantity' => 6,
        'idempotency_key' => 'put-1',
    ])->assertCreated();

    expect(asCustomer($this->staff->customer, fn () => (string) StockBalance::query()->where('location_id', $this->bin->id)->value('quantity')))->toBe('6.0000');
});

it('refuses to put stock away into another dock or a virtual location', function () {
    $supplier = asCustomer($this->staff->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Supplier));

    $this->actingAs($this->staff)->postJson('/api/putaway', [
        'from_location_id' => $this->dock->id,
        'to_location_id' => $supplier->id,
        'sku_id' => $this->sku->id,
        'quantity' => 1,
        'idempotency_key' => 'put-2',
    ])->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
});

it('refuses to put away more than is on the dock', function () {
    $this->actingAs($this->staff)->postJson('/api/putaway', [
        'from_location_id' => $this->dock->id,
        'to_location_id' => $this->bin->id,
        'sku_id' => $this->sku->id,
        'quantity' => 11,
        'idempotency_key' => 'put-3',
    ])->assertUnprocessable()->assertJsonPath('message', fn ($message) => str_contains($message, 'Not enough available stock'));
});
