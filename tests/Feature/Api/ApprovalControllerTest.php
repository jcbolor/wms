<?php

use App\Enums\ApprovalAction;
use App\Enums\Permission;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->staff = userWithPermissions([Permission::TransfersRequest]);
    $customer = $this->staff->customer;
    $this->leaderRole = asCustomer($customer, fn () => Role::factory()->create());
    $this->leader = User::factory()->for($customer)->create();
    $this->leader->roles()->attach($this->leaderRole);
    approvalRule($customer, ApprovalAction::BinTransfer, $this->leaderRole);

    ['warehouse' => $warehouse, 'bin' => $bin, 'sku' => $sku] = stockSetup($customer);
    $other = asCustomer($customer, fn () => Location::factory()->for($warehouse)->create());
    stockUp($this->staff, $bin, $sku, '5');

    $this->actingAs($this->staff)->postJson('/api/transfers', ['from_location_id' => $bin->id, 'to_location_id' => $other->id, 'sku_id' => $sku->id, 'quantity' => 2]);
});

it('shows a request only in the approver\'s inbox', function () {
    $this->actingAs($this->leader)->getJson('/api/approvals/inbox')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->staff)->getJson('/api/approvals/inbox')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->leader)->getJson('/api/approvals/inbox/count')->assertJsonPath('data.count', 1);
});

it('approves from the inbox, which releases the transfer for carrying out', function () {
    $id = $this->actingAs($this->leader)->getJson('/api/approvals/inbox')->json('data.0.id');

    $this->postJson("/api/approvals/{$id}/decide", ['approve' => true])->assertOk()->assertJsonPath('data.status', 'approved');

    $this->actingAs($this->staff)->getJson('/api/transfers')->assertJsonPath('data.0.status', 'approved');
});

it('requires a reason to reject', function () {
    $id = $this->actingAs($this->leader)->getJson('/api/approvals/inbox')->json('data.0.id');

    $this->postJson("/api/approvals/{$id}/decide", ['approve' => false])
        ->assertUnprocessable()->assertJsonValidationErrors(['comment' => 'Say why you are rejecting it.']);
});

it('refuses a decision from someone the request is not waiting for', function () {
    $id = $this->actingAs($this->leader)->getJson('/api/approvals/inbox')->json('data.0.id');

    $this->actingAs($this->staff)->postJson("/api/approvals/{$id}/decide", ['approve' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('approval');
});
