<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\StockStatus;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Approvals\ApprovalWorkflow;

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->receiver = userWithPermissions([Permission::ReceivingPerform, Permission::ReceivingCheck], $this->customer);
    $this->checker = userWithPermissions([Permission::ReceivingCheck], $this->customer);
    ['warehouse' => $this->warehouse, 'sku' => $this->sku] = stockSetup($this->customer);
    $this->dock = asCustomer($this->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Dock));
});

function createReceipt(array $lineOverrides = []): array
{
    $sku = test()->sku;

    return test()->actingAs(test()->receiver)->postJson('/api/receipts', [
        'warehouse_id' => test()->warehouse->id,
        'reference' => 'PO-1001',
        'lines' => [['sku_id' => $sku->id, 'uom_id' => $sku->base_uom_id, 'expected_quantity' => 10, ...$lineOverrides]],
    ])->assertCreated()->json('data');
}

function dockStock(StockStatus $status = StockStatus::Available): string
{
    return asCustomer(test()->customer, fn () => (string) (StockBalance::query()->where('location_id', test()->dock->id)->where('stock_status', $status)->value('quantity') ?? '0.0000'));
}

it('numbers a new receipt and starts it as To count', function () {
    $receipt = createReceipt();

    expect($receipt['receipt_no'])->toBe('RCV-000001')
        ->and($receipt['status'])->toBe('draft');
});

it('posts accepted stock to the dock when both counts match', function () {
    $receipt = createReceipt();
    $line = $receipt['lines'][0]['id'];

    $this->actingAs($this->receiver)->postJson("/api/receipts/{$receipt['id']}/count", ['lines' => [$line => ['received_quantity' => 10]]])
        ->assertOk()->assertJsonPath('data.status', 'counted');
    $this->actingAs($this->checker)->postJson("/api/receipts/{$receipt['id']}/check", ['lines' => [$line => ['checked_quantity' => 10]]])
        ->assertOk()->assertJsonPath('data.status', 'completed');

    expect(dockStock())->toBe('10.0000');
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('hides the receiver\'s count from the checker until the check is done', function () {
    $receipt = createReceipt();
    $line = $receipt['lines'][0]['id'];
    $this->actingAs($this->receiver)->postJson("/api/receipts/{$receipt['id']}/count", ['lines' => [$line => ['received_quantity' => 10]]]);

    $this->actingAs($this->checker)->getJson("/api/receipts/{$receipt['id']}")->assertJsonPath('data.lines.0.received_quantity', null);
    $this->actingAs($this->receiver)->getJson("/api/receipts/{$receipt['id']}")->assertJsonPath('data.lines.0.received_quantity', '10.0000');
});

it('does not let the receiver check their own count', function () {
    $receipt = createReceipt();
    $line = $receipt['lines'][0]['id'];
    $this->actingAs($this->receiver)->postJson("/api/receipts/{$receipt['id']}/count", ['lines' => [$line => ['received_quantity' => 10]]]);

    $this->actingAs($this->receiver)->postJson("/api/receipts/{$receipt['id']}/check", ['lines' => [$line => ['checked_quantity' => 10]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['receipt' => 'The independent check must be done by someone other than the receiver.']);
});

it('sends differing counts for approval and posts the checked quantity once approved', function () {
    $managerRole = asCustomer($this->customer, function () {
        $role = Role::factory()->create();
        ApprovalRule::factory()->create(['action' => ApprovalAction::ReceivingDiscrepancy])->steps()->create(['sequence' => 1, 'role_id' => $role->id]);

        return $role;
    });
    $manager = User::factory()->for($this->customer)->create();
    $manager->roles()->attach($managerRole);

    $receipt = createReceipt();
    $line = $receipt['lines'][0]['id'];
    $this->actingAs($this->receiver)->postJson("/api/receipts/{$receipt['id']}/count", ['lines' => [$line => ['received_quantity' => 10]]]);
    $this->actingAs($this->checker)->postJson("/api/receipts/{$receipt['id']}/check", ['lines' => [$line => ['checked_quantity' => 9, 'rejected_quantity' => 1, 'reject_reason' => 'Cracked lens']]])
        ->assertOk()->assertJsonPath('data.status', 'discrepancy');

    expect(dockStock())->toBe('0.0000');

    $request = asCustomer($this->customer, fn () => ApprovalRequest::query()->sole());
    asCustomer($this->customer, fn () => app(ApprovalWorkflow::class)->decide($request, $manager, true));

    expect(dockStock())->toBe('8.0000')
        ->and(dockStock(StockStatus::Quarantine))->toBe('1.0000');
});

it('refuses a discrepancy when no approval rule is set up', function () {
    $receipt = createReceipt();
    $line = $receipt['lines'][0]['id'];
    $this->actingAs($this->receiver)->postJson("/api/receipts/{$receipt['id']}/count", ['lines' => [$line => ['received_quantity' => 12]]]);

    $this->actingAs($this->checker)->postJson("/api/receipts/{$receipt['id']}/check", ['lines' => [$line => ['checked_quantity' => 12]]])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No active approval rule is set up for Receiving discrepancy. Set one up under Approval rules.');
});

it('requires a lot number for lot-tracked SKUs', function () {
    asCustomer($this->customer, fn () => $this->sku->update(['track_lot' => true]));

    $this->actingAs($this->receiver)->postJson('/api/receipts', [
        'warehouse_id' => $this->warehouse->id,
        'lines' => [['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'expected_quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('lines.0.lot_no');
});

it('refuses costs from someone without the costs permission', function () {
    $this->actingAs($this->receiver)->postJson('/api/receipts', [
        'warehouse_id' => $this->warehouse->id,
        'lines' => [['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'unit_cost' => 120]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['lines.0.unit_cost' => 'You do not have permission to enter costs.']);
});

it('returns 403 to someone who cannot receive', function () {
    $this->actingAs(userWithPermissions([Permission::StockView], $this->customer))
        ->postJson('/api/receipts', [])->assertForbidden();
});

it('records the chosen supplier and keeps its name on the receipt', function () {
    $supplier = asCustomer($this->customer, fn () => Supplier::factory()->create(['name' => 'Rudy Project Asia']));

    $receipt = createReceipt([]);
    $this->actingAs($this->receiver)->putJson("/api/receipts/{$receipt['id']}", [
        'warehouse_id' => $this->warehouse->id,
        'supplier_id' => $supplier->id,
        'lines' => [['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'expected_quantity' => 10]],
    ])->assertOk()->assertJsonPath('data.supplier_id', $supplier->id)->assertJsonPath('data.supplier_name', 'Rudy Project Asia');
});

it('refuses another company\'s supplier or an inactive one', function () {
    $foreign = asCustomer(Customer::factory()->create(), fn () => Supplier::factory()->create());
    $inactive = asCustomer($this->customer, fn () => Supplier::factory()->create(['is_active' => false]));

    foreach ([$foreign, $inactive] as $supplier) {
        $this->actingAs($this->receiver)->postJson('/api/receipts', [
            'warehouse_id' => $this->warehouse->id,
            'supplier_id' => $supplier->id,
            'lines' => [['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'expected_quantity' => 10]],
        ])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
    }
});

it('asks before saving a second receipt with the same supplier and reference', function () {
    $supplier = asCustomer($this->customer, fn () => Supplier::factory()->create(['name' => 'Asia Sports']));
    $receipt = fn (array $extra = []) => $this->actingAs($this->receiver)->postJson('/api/receipts', [
        'warehouse_id' => $this->warehouse->id,
        'supplier_id' => $supplier->id,
        'reference' => '1234',
        'lines' => [['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'expected_quantity' => 5]],
        ...$extra,
    ]);

    $first = $receipt()->assertCreated()->json('data.receipt_no');

    $receipt()->assertUnprocessable()->assertJsonValidationErrors('duplicate_reference')
        ->assertJsonPath('errors.duplicate_reference.0', fn (string $message) => str_contains($message, "Reference 1234 from Asia Sports is already on {$first}"));
    $receipt(['confirm_duplicate' => true])->assertCreated();
    $receipt(['reference' => '5678'])->assertCreated();
});

it('does not ask about a cancelled receipt, an old one, or when the company turned it off', function () {
    $again = fn () => $this->actingAs($this->receiver)->postJson('/api/receipts', ['warehouse_id' => $this->warehouse->id, 'reference' => 'PO-1001', 'lines' => [['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'expected_quantity' => 1]]]);
    $cancelAll = fn () => asCustomer($this->customer, fn () => Receipt::query()->where('reference', 'PO-1001')->update(['status' => ReceiptStatus::Cancelled]));

    createReceipt();
    $again()->assertUnprocessable();
    $cancelAll();
    $again()->assertCreated();

    $this->customer->update(['settings' => ['duplicate_reference_days' => 0]]);
    $again()->assertCreated();

    $this->customer->update(['settings' => ['duplicate_reference_days' => 30]]);
    $this->travel(31)->days();
    $again()->assertCreated();
});

it('searches the list by the start of a field or of any word in the reference or supplier', function () {
    asCustomer($this->customer, function () {
        Receipt::factory()->for($this->warehouse)->create(['receipt_no' => 'RCV-000777', 'reference' => 'PO-EYE-9', 'supplier_name' => 'Acme Optical Supply']);
        Receipt::factory()->for($this->warehouse)->create(['receipt_no' => 'RCV-000778', 'reference' => 'DR-55', 'supplier_name' => 'Bright Frames']);
    });
    asCustomer(Customer::factory()->create(), fn () => Receipt::factory()->create(['reference' => 'PO-EYE-1', 'supplier_name' => 'Acme Optical Supply']));
    $found = fn (string $term) => $this->actingAs($this->receiver)->getJson('/api/receipts?search='.urlencode($term))->assertOk()->json('data.*.receipt_no');

    expect($found('eye'))->toBe(['RCV-000777'])
        ->and($found('optical acme'))->toBe(['RCV-000777'])
        ->and($found('rcv-00077'))->toBe(['RCV-000778', 'RCV-000777'])
        ->and($found('bright'))->toBe(['RCV-000778'])
        ->and($found('ptical'))->toBe([])
        ->and($found('--'))->toBe([]);
});
