<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\StockReservation;
use App\Models\Store;
use App\Notifications\StockRequestDispatched;
use App\Support\Outbound\OutboundService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->requestor = userWithPermissions([Permission::StockRequestsCreate, Permission::DeliveriesConfirm], $this->customer);
    $this->picker = userWithPermissions([Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform], $this->customer);
    $this->checker = userWithPermissions([Permission::PackingVerify], $this->customer);
    ['warehouse' => $this->warehouse, 'bin' => $this->older, 'sku' => $this->sku] = stockSetup($this->customer);
    $this->newer = asCustomer($this->customer, fn () => Location::factory()->for($this->warehouse)->create(['code' => 'B-01-01']));
    $this->store = asCustomer($this->customer, fn () => Store::factory()->create());
    approvalRule($this->customer, ApprovalAction::StockRequest);

    stockUp($this->picker, $this->older, $this->sku, '4');
    $this->travel(1)->minutes();
    stockUp($this->picker, $this->newer, $this->sku, '10');
});

function raiseRequest(string $quantity): array
{
    return test()->actingAs(test()->requestor)->postJson('/api/stock-requests', [
        'warehouse_id' => test()->warehouse->id,
        'store_id' => test()->store->id,
        'lines' => [['sku_id' => test()->sku->id, 'quantity' => $quantity]],
    ])->assertCreated()->json('data');
}

function quantityAt(Location $location): string
{
    return asCustomer(test()->customer, fn () => (string) (StockBalance::query()->where('location_id', $location->id)->value('quantity') ?? '0.0000'));
}

it('allocates oldest stock first, across bins', function () {
    $request = raiseRequest('6');

    expect($request['status'])->toBe('allocated')
        ->and(collect($request['lines'][0]['picks'])->pluck('quantity', 'location.code')->all())->toBe(['A-01-01' => '4.0000', 'B-01-01' => '2.0000']);
});

it('runs a request from picking through delivery', function () {
    Notification::fake();
    $request = raiseRequest('6');
    $picks = $request['lines'][0]['picks'];

    foreach ($picks as $index => $pick) {
        $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
            'pick_id' => $pick['id'], 'scanned_location_id' => $pick['location']['id'], 'scanned_sku_id' => $this->sku->id,
            'quantity' => $pick['quantity'], 'idempotency_key' => "pick-{$index}",
        ])->assertOk();
    }

    $staging = asCustomer($this->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Staging));
    expect(quantityAt($staging))->toBe('6.0000')->and(quantityAt($this->older))->toBe('0.0000');

    $request = $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/packages", ['items' => [['sku_id' => $this->sku->id, 'quantity' => 6]]])
        ->assertOk()->assertJsonPath('data.status', 'picked')->json('data');
    $package = $request['packages'][0];

    $this->actingAs($this->checker)->postJson("/api/packages/{$package['id']}/verify", ['counts' => [$this->sku->id => 6]])
        ->assertOk()->assertJsonPath('data.status', 'packed');

    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/dispatch", ['driver_name' => 'Juan Driver', 'vehicle_plate' => 'ABC 1234'])
        ->assertOk()->assertJsonPath('data.status', 'dispatched');
    expect(quantityAt($staging))->toBe('0.0000');
    Notification::assertSentTo($this->requestor, StockRequestDispatched::class, fn ($mail) => $mail->requestNo === $request['request_no'] && $mail->packageCount === 1);
    Notification::assertNotSentTo($this->picker, StockRequestDispatched::class);

    $item = $package['items'][0]['id'];
    $this->actingAs($this->requestor)->postJson("/api/packages/{$package['id']}/receive", ['received' => [$item => 6]])
        ->assertOk()->assertJsonPath('data.status', 'delivered');

    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('refuses a pick from the wrong bin', function () {
    $request = raiseRequest('2');
    $pick = $request['lines'][0]['picks'][0];

    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
        'pick_id' => $pick['id'], 'scanned_location_id' => $this->newer->id, 'scanned_sku_id' => $this->sku->id, 'quantity' => 2, 'idempotency_key' => 'k',
    ])->assertUnprocessable()->assertJsonValidationErrors(['location' => 'Wrong bin: pick from A-01-01.']);
});

it('releases the rest of a short pick', function () {
    $request = raiseRequest('4');
    $pick = $request['lines'][0]['picks'][0];

    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
        'pick_id' => $pick['id'], 'scanned_location_id' => $this->older->id, 'scanned_sku_id' => $this->sku->id, 'quantity' => 3, 'short' => true, 'idempotency_key' => 'k',
    ])->assertOk()
        ->assertJsonPath('data.status', 'picked')
        ->assertJsonPath('data.lines.0.picked_quantity', '3.0000')
        ->assertJsonPath('data.lines.0.allocated_quantity', '3.0000');
});

it('leaves a line short when there is not enough stock', function () {
    $request = raiseRequest('20');

    expect($request['lines'][0]['allocated_quantity'])->toBe('14.0000');
});

it('does not let the packer verify their own package, and rejects wrong counts', function () {
    $request = raiseRequest('2');
    $pick = $request['lines'][0]['picks'][0];
    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
        'pick_id' => $pick['id'], 'scanned_location_id' => $this->older->id, 'scanned_sku_id' => $this->sku->id, 'quantity' => 2, 'idempotency_key' => 'k',
    ]);
    $package = $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/packages", ['items' => [['sku_id' => $this->sku->id, 'quantity' => 2]]])->json('data.packages.0');

    $this->actingAs($this->checker)->postJson("/api/packages/{$package['id']}/verify", ['counts' => [$this->sku->id => 1]])
        ->assertUnprocessable()->assertJsonValidationErrors(['package' => 'The counts do not match what was packed. Open the package and repack it.']);
});

it('releases allocations when a request is cancelled', function () {
    $request = raiseRequest('4');

    $this->actingAs($this->requestor)->postJson("/api/stock-requests/{$request['id']}/cancel")->assertNoContent();

    $again = raiseRequest('4');
    expect($again['lines'][0]['picks'][0]['location']['code'])->toBe('A-01-01');
});

it('reports a delivery shortfall as a discrepancy', function () {
    $request = raiseRequest('4');
    $pick = $request['lines'][0]['picks'][0];
    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
        'pick_id' => $pick['id'], 'scanned_location_id' => $pick['location']['id'], 'scanned_sku_id' => $this->sku->id,
        'quantity' => '4', 'idempotency_key' => 'pick-short',
    ])->assertOk();
    $package = $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/packages", ['items' => [['sku_id' => $this->sku->id, 'quantity' => 4]]])
        ->assertOk()->json('data.packages.0');
    $this->actingAs($this->checker)->postJson("/api/packages/{$package['id']}/verify", ['counts' => [$this->sku->id => 4]])->assertOk();
    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/dispatch", ['driver_name' => 'Juan Driver', 'vehicle_plate' => 'ABC 1234'])->assertOk();

    $this->actingAs($this->requestor)->postJson("/api/packages/{$package['id']}/receive", ['received' => [$package['items'][0]['id'] => 3], 'note' => 'One missing'])
        ->assertOk();

    $viewer = userWithPermissions([Permission::ReportsView], $this->customer);
    $this->actingAs($viewer)->getJson('/api/reports/discrepancies')
        ->assertOk()
        ->assertJsonPath('data.0.kind', 'Delivery')
        ->assertJsonPath('data.0.difference', '-1');
});

it('returns 422 when a pick that is already done is confirmed again, and moves no more stock', function () {
    $request = raiseRequest('6');
    $pick = $request['lines'][0]['picks'][0];
    $confirm = fn (string $key) => $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/pick", [
        'pick_id' => $pick['id'], 'scanned_location_id' => $this->older->id, 'scanned_sku_id' => $this->sku->id, 'quantity' => 4, 'idempotency_key' => $key,
    ]);
    $confirm('first')->assertOk()->assertJsonPath('data.status', 'picking')->assertJsonPath('data.lines.0.picked_quantity', '4.0000');

    $confirm('second')->assertUnprocessable()->assertJsonValidationErrors(['allocation' => 'This pick is no longer open.']);

    expect(quantityAt($this->older))->toBe('0.0000')
        ->and(showRequestLine($request['id'], 'picked_quantity'))->toBe('4.0000');
});

it('returns 422 for a dispatch before the request is packed, and moves no stock', function () {
    $request = raiseRequest('2');

    $this->actingAs($this->picker)->postJson("/api/stock-requests/{$request['id']}/dispatch", ['driver_name' => 'Juan Driver', 'vehicle_plate' => 'ABC 1234'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('request');

    expect(quantityAt($this->older))->toBe('4.0000');
});

it('leaves an allocated request as it is when it is allocated a second time', function () {
    $request = raiseRequest('6');

    asCustomer($this->customer, fn () => app(OutboundService::class)->allocate(StockRequest::query()->findOrFail($request['id'])));

    expect(asCustomer($this->customer, fn () => StockReservation::query()->pluck('quantity')->all()))->toBe(['4.0000', '2.0000'])
        ->and(showRequestLine($request['id'], 'allocated_quantity'))->toBe('6.0000');
});

function showRequestLine(int $requestId, string $column): string
{
    return asCustomer(test()->customer, fn () => (string) StockRequest::query()->findOrFail($requestId)->lines()->value($column));
}
