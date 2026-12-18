<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\Store;

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->requestor = userWithPermissions([Permission::StockRequestsCreate, Permission::DeliveriesConfirm], $this->customer);
    $this->picker = userWithPermissions([Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform], $this->customer);
    $this->checker = userWithPermissions([Permission::PackingVerify], $this->customer);
    $this->supervisor = userWithPermissions([Permission::AdjustmentsRequest, Permission::StockRequestsView], $this->customer);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->customer);
    $this->store = asCustomer($this->customer, fn () => Store::factory()->create());
    approvalRule($this->customer, ApprovalAction::StockRequest);
    stockUp($this->picker, $this->bin, $this->sku, '10');
});

/**
 * Run a request for 4 through to a delivery where the store counts only 3.
 */
function deliverOneShort(): array
{
    $t = test();
    $request = $t->actingAs($t->requestor)->postJson('/api/stock-requests', [
        'warehouse_id' => $t->warehouse->id, 'store_id' => $t->store->id, 'lines' => [['sku_id' => $t->sku->id, 'quantity' => '4']],
    ])->assertCreated()->json('data');
    $pick = $request['lines'][0]['picks'][0];
    $t->actingAs($t->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
        'pick_id' => $pick['id'], 'scanned_location_id' => $pick['location']['id'], 'scanned_sku_id' => $t->sku->id, 'quantity' => '4', 'idempotency_key' => "pick-{$request['id']}",
    ])->assertOk();
    $package = $t->actingAs($t->picker)->postJson("/api/stock-requests/{$request['id']}/packages", ['items' => [['sku_id' => $t->sku->id, 'quantity' => 4]]])->json('data.packages.0');
    $t->actingAs($t->checker)->postJson("/api/packages/{$package['id']}/verify", ['counts' => [$t->sku->id => 4]])->assertOk();
    $t->actingAs($t->picker)->postJson("/api/stock-requests/{$request['id']}/dispatch", ['driver_name' => 'Juan', 'vehicle_plate' => 'ABC 1234'])->assertOk();
    $t->actingAs($t->requestor)->postJson("/api/packages/{$package['id']}/receive", ['received' => [$package['items'][0]['id'] => 3], 'note' => 'One missing'])->assertOk();

    return $request;
}

function virtualStock(LocationKind $kind): string
{
    return asCustomer(test()->customer, fn () => (string) (StockBalance::query()
        ->where('location_id', test()->warehouse->locationOfKind($kind)->id)->value('quantity') ?? '0.0000'));
}

it('writes off what the store did not receive once the write-off is approved', function () {
    $approverRole = asCustomer($this->customer, fn () => Role::factory()->create());
    approvalRule($this->customer, ApprovalAction::InventoryAdjustment, $approverRole);
    $manager = userWithPermissions([Permission::ApprovalsView], $this->customer);
    $manager->roles()->attach($approverRole);
    $request = deliverOneShort();

    $this->actingAs($this->supervisor)->postJson("/api/stock-requests/{$request['id']}/shortfall", ['resend' => false])
        ->assertOk()
        ->assertJsonPath('data.shortfalls.0.status', 'pending_approval')
        ->assertJsonPath('data.shortfalls.0.items.0.missing', '1.0000')
        ->assertJsonPath('data.packages.0.items.0.shortfall_id', fn ($id) => $id !== null);

    $this->actingAs($this->supervisor)->postJson("/api/stock-requests/{$request['id']}/shortfall", ['resend' => false])
        ->assertUnprocessable()->assertJsonValidationErrors(['shortfall' => 'Nothing on this request is waiting to be settled.']);
    expect(virtualStock(LocationKind::Dispatched))->toBe('4.0000');

    $approval = asCustomer($this->customer, fn () => ApprovalRequest::query()->where('approvable_type', 'delivery_shortfall')->firstOrFail());
    $this->actingAs($manager)->postJson("/api/approvals/{$approval->id}/decide", ['approve' => true])->assertOk();

    expect(virtualStock(LocationKind::Dispatched))->toBe('3.0000');
    $this->actingAs($this->supervisor)->getJson("/api/stock-requests/{$request['id']}")
        ->assertJsonPath('data.shortfalls.0.status', 'completed')
        ->assertJsonPath('data.shortfalls.0.resend_request', null);
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('sends the missing units again when asked', function () {
    approvalRule($this->customer, ApprovalAction::InventoryAdjustment);
    $request = deliverOneShort();

    $resend = $this->actingAs($this->supervisor)->postJson("/api/stock-requests/{$request['id']}/shortfall", ['resend' => true, 'note' => 'Lost in transit'])
        ->assertOk()
        ->assertJsonPath('data.shortfalls.0.status', 'completed')
        ->json('data.shortfalls.0.resend_request');

    $again = asCustomer($this->customer, fn () => StockRequest::query()->with('lines')->findOrFail($resend['id']));
    expect($again->backorder_of_id)->toBe($request['id'])
        ->and($again->status->value)->toBe('allocated')
        ->and($again->lines->sole()->quantity)->toBe('1.0000');
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('lets a rejected write-off be raised again', function () {
    $approverRole = asCustomer($this->customer, fn () => Role::factory()->create());
    approvalRule($this->customer, ApprovalAction::InventoryAdjustment, $approverRole);
    $manager = userWithPermissions([Permission::ApprovalsView], $this->customer);
    $manager->roles()->attach($approverRole);
    $request = deliverOneShort();

    $this->actingAs($this->supervisor)->postJson("/api/stock-requests/{$request['id']}/shortfall", ['resend' => false])->assertOk();
    $approval = asCustomer($this->customer, fn () => ApprovalRequest::query()->where('approvable_type', 'delivery_shortfall')->firstOrFail());
    $this->actingAs($manager)->postJson("/api/approvals/{$approval->id}/decide", ['approve' => false, 'comment' => 'Driver found it'])->assertOk();

    expect(virtualStock(LocationKind::Dispatched))->toBe('4.0000');
    $this->actingAs($this->supervisor)->postJson("/api/stock-requests/{$request['id']}/shortfall", ['resend' => true])
        ->assertOk()->assertJsonPath('data.shortfalls.0.status', 'rejected')->assertJsonPath('data.shortfalls.1.status', 'pending_approval');
});

it('refuses a write-off from someone who cannot request adjustments', function () {
    approvalRule($this->customer, ApprovalAction::InventoryAdjustment);
    $request = deliverOneShort();

    $this->actingAs($this->requestor)->postJson("/api/stock-requests/{$request['id']}/shortfall", ['resend' => true])->assertForbidden();
});
