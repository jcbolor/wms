<?php

use App\Enums\ApprovalAction;
use App\Enums\Permission;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockBalance;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->staff = userWithPermissions([Permission::TransfersRequest, Permission::TransfersPerform]);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->staff->customer);
    $this->destination = asCustomer($this->staff->customer, fn () => Location::factory()->for($this->warehouse)->create(['code' => 'B-01-01']));
    stockUp($this->staff, $this->bin, $this->sku, '10');
});

function requestTransfer(string $quantity): TestResponse
{
    return test()->actingAs(test()->staff)->postJson('/api/transfers', [
        'from_location_id' => test()->bin->id,
        'to_location_id' => test()->destination->id,
        'sku_id' => test()->sku->id,
        'quantity' => $quantity,
    ]);
}

it('approves a small transfer automatically and moves stock once both bins are scanned', function () {
    approvalRule($this->staff->customer, ApprovalAction::BinTransfer);

    $transfer = requestTransfer('4')->assertCreated()->assertJsonPath('data.status', 'approved')->json('data');

    $this->postJson("/api/transfers/{$transfer['id']}/perform", [
        'scanned_from_location_id' => $this->bin->id,
        'scanned_to_location_id' => $this->destination->id,
        'idempotency_key' => 'tr-1',
    ])->assertOk()->assertJsonPath('data.status', 'completed');

    expect(asCustomer($this->staff->customer, fn () => (string) StockBalance::query()->where('location_id', $this->destination->id)->value('quantity')))->toBe('4.0000');
});

it('waits for approval when the rule needs a sign-off', function () {
    approvalRule($this->staff->customer, ApprovalAction::BinTransfer, asCustomer($this->staff->customer, fn () => Role::factory()->create()));

    requestTransfer('4')->assertCreated()->assertJsonPath('data.status', 'pending_approval');
});

it('refuses to carry out a transfer when the scanned bins do not match', function () {
    approvalRule($this->staff->customer, ApprovalAction::BinTransfer);
    $transfer = requestTransfer('4')->json('data');

    $this->postJson("/api/transfers/{$transfer['id']}/perform", [
        'scanned_from_location_id' => $this->destination->id,
        'scanned_to_location_id' => $this->bin->id,
        'idempotency_key' => 'tr-2',
    ])->assertUnprocessable()->assertJsonValidationErrors(['transfer' => 'The scanned bins do not match this transfer.']);
});

it('refuses to request more than the bin can spare', function () {
    approvalRule($this->staff->customer, ApprovalAction::BinTransfer);

    requestTransfer('11')->assertUnprocessable()->assertJsonValidationErrors(['quantity' => 'Only 10 can be moved from A-01-01.']);
});

it('refuses a transfer when no approval rule is set up', function () {
    requestTransfer('1')->assertUnprocessable()->assertJsonPath('message', 'No active approval rule is set up for Bin transfer. Set one up under Approval rules.');
});
