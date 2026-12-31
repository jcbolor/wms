<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockTransactionType;
use App\Models\ApprovalRule;
use App\Models\Location;
use App\Models\Receipt;
use App\Models\Role;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\StockPoster;

it('shows only the work the user can act on, oldest first within its urgency', function () {
    $receiver = userWithPermissions([Permission::ReceivingPerform]);
    ['warehouse' => $warehouse] = stockSetup($receiver->customer);
    asCustomer($receiver->customer, fn () => Receipt::factory()->for($warehouse)->count(2)->create());

    $this->actingAs($receiver)->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonCount(1, 'data.attention')
        ->assertJsonPath('data.attention.0.key', 'to_count')
        ->assertJsonPath('data.attention.0.label', 'receipts to count')
        ->assertJsonPath('data.attention.0.count', 2)
        ->assertJsonPath('data.attention.0.route', ['name' => 'receipts', 'query' => ['status' => 'draft']]);
});

it('flags work that has waited more than a day', function () {
    $receiver = userWithPermissions([Permission::ReceivingPerform]);
    ['warehouse' => $warehouse] = stockSetup($receiver->customer);
    asCustomer($receiver->customer, fn () => Receipt::factory()->for($warehouse)->create());

    $this->travel(25)->hours();

    $this->actingAs($receiver)->getJson('/api/dashboard')->assertJsonPath('data.attention.0.level', 'warning');
});

it('puts overdue approvals first, flagged', function () {
    $receiver = userWithPermissions([Permission::ReceivingPerform]);
    $customer = $receiver->customer;
    ['warehouse' => $warehouse, 'bin' => $bin, 'sku' => $sku] = stockSetup($customer);
    asCustomer($customer, fn () => Receipt::factory()->for($warehouse)->create());

    $role = asCustomer($customer, fn () => Role::factory()->create());
    $receiver->roles()->attach($role);
    asCustomer($customer, function () use ($role) {
        $rule = ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer]);
        $rule->steps()->create(['sequence' => 1, 'role_id' => $role->id, 'sla_minutes' => 60]);
    });
    $requester = userWithPermissions([Permission::TransfersRequest], $customer);
    $other = asCustomer($customer, fn () => Location::factory()->for($warehouse)->create());
    stockUp($requester, $bin, $sku, '5');
    $this->actingAs($requester)->postJson('/api/transfers', ['from_location_id' => $bin->id, 'to_location_id' => $other->id, 'sku_id' => $sku->id, 'quantity' => 1])->assertCreated();

    $this->travel(2)->hours();

    $this->actingAs($receiver)->getJson('/api/dashboard')
        ->assertJsonPath('data.attention.0.key', 'approvals')
        ->assertJsonPath('data.attention.0.level', 'danger')
        ->assertJsonPath('data.attention.0.flag.text', '1 overdue')
        ->assertJsonPath('data.attention.1.key', 'to_count');
});

it('hides the stock snapshot and activity from people without stock access', function () {
    $this->actingAs(userWithPermissions([Permission::StockRequestsCreate]))->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.stock', null)
        ->assertJsonPath('data.activity', null)
        ->assertJsonPath('data.inbound', null);
});

it('summarises stock and recent movements, with value only for people who see costs', function () {
    $viewer = userWithPermissions([Permission::StockView]);
    ['bin' => $bin, 'sku' => $sku] = stockSetup($viewer->customer);
    stockUp($viewer, $bin, $sku, '12');

    $this->actingAs($viewer)->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.stock.units_on_hand', '12')
        ->assertJsonPath('data.stock.skus_in_stock', 1)
        ->assertJsonPath('data.stock.value', null)
        ->assertJsonPath('data.stock.value_visible', false)
        ->assertJsonPath('data.activity.0.type', 'Opening balance')
        ->assertJsonPath('data.activity.0.units', '12')
        ->assertJsonPath('data.activity.0.by', $viewer->name);
});

it('counts the units of a movement that leaves the warehouse', function () {
    $viewer = userWithPermissions([Permission::StockView]);
    ['warehouse' => $warehouse, 'bin' => $bin, 'sku' => $sku] = stockSetup($viewer->customer);
    stockUp($viewer, $bin, $sku, '12');
    asCustomer($viewer->customer, function () use ($warehouse, $bin, $sku) {
        $out = new LedgerLine($bin, $sku->id, '-5');
        app(StockPoster::class)->post(StockTransactionType::Adjustment, $warehouse, [$out, $out->opposite($warehouse->locationOfKind(LocationKind::Adjustment))], 'five-out');
    });

    $this->actingAs($viewer)->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.stock.units_on_hand', '7')
        ->assertJsonPath('data.activity.0.units', '5');
});

it('filters a list by several statuses from a dashboard link', function () {
    $viewer = userWithPermissions([Permission::StockView]);
    ['warehouse' => $warehouse] = stockSetup($viewer->customer);
    asCustomer($viewer->customer, function () use ($warehouse) {
        Receipt::factory()->for($warehouse)->create(['status' => 'draft']);
        Receipt::factory()->for($warehouse)->create(['status' => 'counted']);
        Receipt::factory()->for($warehouse)->create(['status' => 'completed']);
    });

    $this->actingAs($viewer)->getJson('/api/receipts?status=draft,counted')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/receipts?status=draft,nonsense')->assertUnprocessable()->assertJsonValidationErrors('status');
});

it('shows stock value as unknown, not zero, when nothing has a cost', function () {
    $finance = userWithPermissions([Permission::StockView, Permission::CostsView]);
    ['bin' => $bin, 'sku' => $sku] = stockSetup($finance->customer);
    stockUp($finance, $bin, $sku, '5');

    $this->actingAs($finance)->getJson('/api/dashboard')
        ->assertJsonPath('data.stock.value_visible', true)
        ->assertJsonPath('data.stock.value', null);
});

it('keeps the stock snapshot for the configured time, then works it out again', function () {
    config(['warepro.cache.dashboard_stock_seconds' => 60]);
    $viewer = userWithPermissions([Permission::StockView]);
    ['bin' => $bin, 'sku' => $sku] = stockSetup($viewer->customer);
    stockUp($viewer, $bin, $sku, '5');
    $this->actingAs($viewer)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stock.units_on_hand', '5');

    stockUp($viewer, $bin, $sku, '3');

    $this->actingAs($viewer)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stock.units_on_hand', '5');

    $this->travel(61)->seconds();

    $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stock.units_on_hand', '8');
});

it('works the stock snapshot out every time when keeping it is turned off', function () {
    config(['warepro.cache.dashboard_stock_seconds' => 0]);
    $viewer = userWithPermissions([Permission::StockView]);
    ['bin' => $bin, 'sku' => $sku] = stockSetup($viewer->customer);
    stockUp($viewer, $bin, $sku, '5');
    $this->actingAs($viewer)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stock.units_on_hand', '5');

    stockUp($viewer, $bin, $sku, '3');

    $this->actingAs($viewer)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stock.units_on_hand', '8');
});

it('does not share one company\'s stock snapshot with another', function () {
    config(['warepro.cache.dashboard_stock_seconds' => 60]);
    $viewer = userWithPermissions([Permission::StockView]);
    ['bin' => $bin, 'sku' => $sku] = stockSetup($viewer->customer);
    stockUp($viewer, $bin, $sku, '5');
    $this->actingAs($viewer)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stock.units_on_hand', '5');

    $this->actingAs(userWithPermissions([Permission::StockView]))->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.stock.units_on_hand', '0');
});
