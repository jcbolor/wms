<?php

use App\Enums\ApprovalAction;
use App\Enums\Permission;
use App\Models\ApprovalRequest;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\User;
use App\Support\Approvals\ApprovalWorkflow;

beforeEach(function () {
    $this->planner = userWithPermissions([Permission::CountsManage]);
    $customer = $this->planner->customer;
    $this->counter = userWithPermissions([Permission::CountsPerform], $customer);
    $this->recounter = userWithPermissions([Permission::CountsPerform], $customer);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($customer);
    stockUp($this->planner, $this->bin, $this->sku, '10');
});

function planCount(): array
{
    return test()->actingAs(test()->planner)->postJson('/api/cycle-counts', [
        'warehouse_id' => test()->warehouse->id,
        'location_ids' => [test()->bin->id],
    ])->assertCreated()->json('data');
}

it('hides system quantities from counters', function () {
    $count = planCount();

    $this->actingAs($this->counter)->getJson("/api/cycle-counts/{$count['id']}")
        ->assertOk()
        ->assertJsonPath('data.lines.0.system_quantity', null);
});

it('posts nothing and closes when the count matches', function () {
    $count = planCount();
    $line = $count['lines'][0]['id'];

    $this->actingAs($this->counter)->postJson("/api/cycle-counts/{$count['id']}/count", ['lines' => [$line => 10]])
        ->assertOk()->assertJsonPath('data.status', 'posted');
});

it('asks for a recount by someone else, then posts the approved difference', function () {
    $managerRole = asCustomer($this->planner->customer, fn () => Role::factory()->create());
    $manager = User::factory()->for($this->planner->customer)->create();
    $manager->roles()->attach($managerRole);
    approvalRule($this->planner->customer, ApprovalAction::CycleCountVariance, $managerRole);

    $count = planCount();
    $line = $count['lines'][0]['id'];

    $this->actingAs($this->counter)->postJson("/api/cycle-counts/{$count['id']}/count", ['lines' => [$line => 8]])
        ->assertOk()->assertJsonPath('data.status', 'recount')->assertJsonPath('data.lines.0.needs_recount', true);

    $this->actingAs($this->counter)->postJson("/api/cycle-counts/{$count['id']}/recount", ['lines' => [$line => 8]])
        ->assertUnprocessable()->assertJsonValidationErrors(['count' => 'The recount must be done by someone other than the first counter.']);

    $this->actingAs($this->recounter)->postJson("/api/cycle-counts/{$count['id']}/recount", ['lines' => [$line => 8]])
        ->assertOk()->assertJsonPath('data.status', 'pending_approval')->assertJsonPath('data.lines.0.variance', '-2.0000');

    $request = asCustomer($this->planner->customer, fn () => ApprovalRequest::query()->sole());
    asCustomer($this->planner->customer, fn () => app(ApprovalWorkflow::class)->decide($request, $manager, true));

    expect(asCustomer($this->planner->customer, fn () => (string) StockBalance::query()->where('location_id', $this->bin->id)->value('quantity')))->toBe('8.0000');
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('closes without approval when the recount matches the system', function () {
    $count = planCount();
    $line = $count['lines'][0]['id'];
    $this->actingAs($this->counter)->postJson("/api/cycle-counts/{$count['id']}/count", ['lines' => [$line => 8]]);

    $this->actingAs($this->recounter)->postJson("/api/cycle-counts/{$count['id']}/recount", ['lines' => [$line => 10]])
        ->assertOk()->assertJsonPath('data.status', 'posted');
});
