<?php

use App\Enums\Permission;
use App\Enums\StockRequestStatus;
use App\Models\Customer;
use App\Models\Receipt;
use App\Models\Sku;
use App\Models\StockRequest;
use App\Models\Store;
use App\Models\User;

it('finds SKUs and documents the user may open, grouped by kind', function () {
    $user = userWithPermissions([Permission::MasterDataView, Permission::ReceivingPerform]);
    ['warehouse' => $warehouse] = stockSetup($user->customer);
    asCustomer($user->customer, function () use ($warehouse) {
        Sku::factory()->create(['code' => 'EYE-RX-01']);
        Receipt::factory()->for($warehouse)->create(['receipt_no' => 'RCV-000777', 'reference' => 'PO-EYE-9']);
    });

    $groups = $this->actingAs($user)->getJson('/api/search?q=eye')->assertOk()->json('data');

    expect(collect($groups)->pluck('title')->all())->toBe(['SKUs', 'Receipts'])
        ->and($groups[0]['items'][0]['route'])->toBe(['name' => 'products', 'query' => ['search' => 'EYE-RX-01']])
        ->and($groups[1]['items'][0]['title'])->toBe('RCV-000777');
});

it('leaves out groups the user may not open', function () {
    $user = userWithPermissions([Permission::StockRequestsCreate]);
    asCustomer($user->customer, fn () => Sku::factory()->create(['code' => 'EYE-RX-01']));

    $this->actingAs($user)->getJson('/api/search?q=eye')->assertOk()->assertJsonCount(0, 'data');
});

it('never returns another customer\'s records', function () {
    $user = userWithPermissions([Permission::MasterDataView, Permission::UsersView]);
    $other = Customer::factory()->create();
    asCustomer($other, fn () => Sku::factory()->create(['code' => 'SECRET-1']));
    User::factory()->for($other)->create(['name' => 'Secret Person']);

    $this->actingAs($user)->getJson('/api/search?q=secret')->assertOk()->assertJsonCount(0, 'data');
});

it('needs at least two characters to search', function () {
    $this->actingAs(userWithPermissions([]))->getJson('/api/search?q=e')->assertUnprocessable()->assertJsonValidationErrors('q');
});

it('rings the bell with the same work the dashboard shows', function () {
    $receiver = userWithPermissions([Permission::ReceivingPerform]);
    ['warehouse' => $warehouse] = stockSetup($receiver->customer);
    asCustomer($receiver->customer, fn () => Receipt::factory()->for($warehouse)->count(3)->create());

    $this->actingAs($receiver)->getJson('/api/notifications')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.items.0.key', 'to_count');
});

it('lists open requests by the date they are needed, flagging overdue ones', function () {
    $user = userWithPermissions([Permission::StockRequestsView]);
    ['warehouse' => $warehouse] = stockSetup($user->customer);
    asCustomer($user->customer, function () use ($warehouse, $user) {
        $store = Store::factory()->create();
        $make = fn (string $no, $date, StockRequestStatus $status = StockRequestStatus::Allocated) => StockRequest::create([
            'warehouse_id' => $warehouse->id, 'request_no' => $no, 'store_id' => $store->id, 'status' => $status, 'requested_by' => $user->id, 'needed_by' => $date,
        ]);
        $make('REQ-LATE', today()->subDay());
        $make('REQ-SOON', today()->addDays(2));
        $make('REQ-FAR', today()->addDays(30));
        $make('REQ-DONE', today()->addDay(), StockRequestStatus::Delivered);
    });

    $this->actingAs($user)->getJson('/api/calendar')
        ->assertOk()
        ->assertJsonPath('data.*.request_no', ['REQ-LATE', 'REQ-SOON'])
        ->assertJsonPath('data.0.overdue', true);
});
