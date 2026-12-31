<?php

use App\Enums\Permission;
use App\Enums\StockRequestStatus;
use App\Models\Customer;
use App\Models\Product;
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
        Receipt::factory()->for($warehouse)->create(['receipt_no' => 'RCV-000777', 'reference' => 'EYE-PO-9']);
    });

    $groups = $this->actingAs($user)->getJson('/api/search?q=eye')->assertOk()->json('data');

    expect(collect($groups)->pluck('title')->all())->toBe(['SKUs', 'Receipts'])
        ->and($groups[0]['items'][0]['route'])->toBe(['name' => 'products', 'query' => ['search' => 'EYE-RX-01']])
        ->and($groups[1]['items'][0]['title'])->toBe('RCV-000777');
});

it('matches the start of a field or of any word in a code or name, not the middle of a word', function () {
    $user = userWithPermissions([Permission::MasterDataView, Permission::ReceivingPerform]);
    ['warehouse' => $warehouse] = stockSetup($user->customer);
    asCustomer($user->customer, function () use ($warehouse) {
        Sku::factory()->for(Product::factory()->create(['name' => 'Sample cycling helmet']))->create(['code' => 'SMP-HLM-01']);
        Receipt::factory()->for($warehouse)->create(['receipt_no' => 'RCV-000777', 'reference' => 'PO-EYE-9', 'supplier_name' => 'Acme Optical Supply']);
    });
    $titles = fn (string $term) => collect($this->actingAs($user)->getJson('/api/search?q='.urlencode($term))->assertOk()->json('data'))
        ->flatMap(fn (array $group) => collect($group['items'])->pluck('title'))->all();

    expect($titles('helmet'))->toBe(['SMP-HLM-01'])
        ->and($titles('hlm'))->toBe(['SMP-HLM-01'])
        ->and($titles('cycling hel'))->toBe(['SMP-HLM-01'])
        ->and($titles('eye'))->toBe(['RCV-000777'])
        ->and($titles('optical acme'))->toBe(['RCV-000777'])
        ->and($titles('po eye'))->toBe(['RCV-000777'])
        ->and($titles('rcv-0007'))->toBe(['RCV-000777'])
        ->and($titles('elmet'))->toBe([])
        ->and($titles('00777'))->toBe([])
        ->and($titles('helmet optical'))->toBe([]);
});

it('finds a record by any of its searched fields', function () {
    $user = userWithPermissions([Permission::MasterDataView, Permission::StockRequestsView, Permission::UsersView]);
    ['warehouse' => $warehouse] = stockSetup($user->customer);
    User::factory()->for($user->customer)->create(['name' => 'Ana Cruz', 'email' => 'zed.store@example.test']);
    asCustomer($user->customer, function () use ($warehouse, $user) {
        Sku::factory()->for(Product::factory()->create(['name' => 'Zed Frame']))->create(['code' => 'FRM-01']);
        Sku::factory()->create(['code' => 'LENS-01'])->units()->first()->update(['barcode' => 'ZED480001']);
        StockRequest::create([
            'warehouse_id' => $warehouse->id, 'request_no' => 'REQ-000001', 'store_id' => Store::factory()->create(['name' => 'Zed Optical'])->id,
            'status' => StockRequestStatus::Allocated, 'requested_by' => $user->id,
        ]);
    });

    $groups = collect($this->actingAs($user)->getJson('/api/search?q=zed')->assertOk()->json('data'))->pluck('items', 'title');

    expect(collect($groups['SKUs'])->pluck('title')->all())->toBe(['FRM-01', 'LENS-01'])
        ->and(collect($groups['Stock requests and packages'])->pluck('title')->all())->toBe(['REQ-000001'])
        ->and(collect($groups['People'])->pluck('title')->all())->toBe(['Ana Cruz']);
});

it('lists a record once when several of its fields match, and at most five per kind', function () {
    $user = userWithPermissions([Permission::ReceivingPerform]);
    ['warehouse' => $warehouse] = stockSetup($user->customer);
    asCustomer($user->customer, function () use ($warehouse) {
        Receipt::factory()->for($warehouse)->create(['receipt_no' => 'ZED-000001', 'reference' => 'ZED-PO-1', 'supplier_name' => 'Zed Supply']);
        foreach (range(2, 7) as $number) {
            Receipt::factory()->for($warehouse)->create(['receipt_no' => "RCV-00000{$number}", 'reference' => "DR-{$number}", 'supplier_name' => 'Zed Supply']);
        }
    });

    $this->actingAs($user)->getJson('/api/search?q=zed')
        ->assertOk()
        ->assertJsonPath('data.0.items.*.title', ['RCV-000007', 'RCV-000006', 'RCV-000005', 'RCV-000004', 'RCV-000003']);

    $this->actingAs($user)->getJson('/api/search?q=zed-000')
        ->assertOk()
        ->assertJsonPath('data.0.items.*.title', ['ZED-000001']);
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
