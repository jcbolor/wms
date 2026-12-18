<?php

use App\Enums\ApprovalAction;
use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Store;

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->requestor = userWithPermissions([Permission::StockRequestsCreate, Permission::StockRequestsView], $this->customer);
    $this->picker = userWithPermissions([Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform], $this->customer);
    $this->checker = userWithPermissions([Permission::PackingVerify], $this->customer);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->customer);
    $this->store = asCustomer($this->customer, fn () => Store::factory()->create());
    approvalRule($this->customer, ApprovalAction::StockRequest);
});

function requestStock(string $quantity): array
{
    return test()->actingAs(test()->requestor)->postJson('/api/stock-requests', [
        'warehouse_id' => test()->warehouse->id,
        'store_id' => test()->store->id,
        'lines' => [['sku_id' => test()->sku->id, 'quantity' => $quantity]],
    ])->assertCreated()->json('data');
}

function shipEverythingPicked(array $request): array
{
    foreach ($request['lines'][0]['picks'] as $index => $pick) {
        test()->actingAs(test()->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
            'pick_id' => $pick['id'], 'scanned_location_id' => $pick['location']['id'], 'scanned_sku_id' => test()->sku->id,
            'quantity' => $pick['quantity'], 'idempotency_key' => "pick-{$request['id']}-{$index}",
        ])->assertOk();
    }
    $picked = $request['lines'][0]['allocated_quantity'];
    $package = test()->actingAs(test()->picker)->postJson("/api/stock-requests/{$request['id']}/packages", ['items' => [['sku_id' => test()->sku->id, 'quantity' => $picked]]])
        ->assertOk()->json('data.packages.0');
    test()->actingAs(test()->checker)->postJson("/api/packages/{$package['id']}/verify", ['counts' => [test()->sku->id => $picked]])->assertOk();

    return test()->actingAs(test()->picker)->postJson("/api/stock-requests/{$request['id']}/dispatch", ['driver_name' => 'Juan Driver', 'vehicle_plate' => 'ABC 1234'])
        ->assertOk()->json('data');
}

function showRequest(int $id): array
{
    return test()->actingAs(test()->requestor)->getJson("/api/stock-requests/{$id}")->assertOk()->json('data');
}

it('waits for stock when nothing can be allocated, and fills when stock arrives in a bin', function () {
    $request = requestStock('5');
    expect($request['status'])->toBe('backordered');

    stockUp($this->picker, $this->bin, $this->sku, '8');

    $request = showRequest($request['id']);
    expect($request['status'])->toBe('allocated')
        ->and($request['lines'][0]['allocated_quantity'])->toBe('5.0000');
});

it('carries what a dispatched request could not ship to a backorder', function () {
    stockUp($this->picker, $this->bin, $this->sku, '4');
    $request = requestStock('10');

    $dispatched = shipEverythingPicked($request);

    expect($dispatched['backorders'])->toHaveCount(1)
        ->and($dispatched['backorders'][0]['status'])->toBe('backordered');

    $backorder = showRequest($dispatched['backorders'][0]['id']);
    expect($backorder['backorder_of']['request_no'])->toBe($request['request_no'])
        ->and($backorder['lines'][0]['quantity'])->toBe('6.0000')
        ->and($backorder['approval'])->toBeNull();

    $newer = asCustomer($this->customer, fn () => Location::factory()->for($this->warehouse)->create(['code' => 'B-01-01']));
    stockUp($this->picker, $newer, $this->sku, '20');

    expect(showRequest($backorder['id'])['status'])->toBe('allocated');
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('creates no backorder when the customer turned backorders off', function () {
    $this->customer->update(['settings' => ['create_backorders' => false]]);
    stockUp($this->picker, $this->bin, $this->sku, '4');

    $dispatched = shipEverythingPicked(requestStock('10'));

    expect($dispatched['backorders'])->toBe([]);
});

it('lets the requester cancel a request that is waiting for stock', function () {
    $request = requestStock('5');

    $this->actingAs($this->requestor)->postJson("/api/stock-requests/{$request['id']}/cancel")
        ->assertNoContent();

    stockUp($this->picker, $this->bin, $this->sku, '8');
    expect(showRequest($request['id'])['status'])->toBe('cancelled');
});
