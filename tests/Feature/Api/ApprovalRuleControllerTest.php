<?php

use App\Enums\ApprovalAction;
use App\Enums\Permission;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\Role;

beforeEach(function () {
    $this->admin = userWithPermissions([Permission::ApprovalRulesView, Permission::ApprovalRulesManage]);
    [$this->teamLeader, $this->manager] = asCustomer($this->admin->customer, fn () => Role::factory()->count(2)->create()->all());
});

it('returns 403 without permission to view approval rules', function () {
    $this->actingAs(userWithPermissions([Permission::UsersView]))->getJson('/api/approval-rules')->assertForbidden();
});

it('lists rules with every action that can have one', function () {
    $this->actingAs($this->admin)->getJson('/api/approval-rules')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonCount(count(ApprovalAction::cases()), 'meta.actions');
});

it('requires at least one approval step', function () {
    $this->actingAs($this->admin)->postJson('/api/approval-rules', [
        'action' => ApprovalAction::BinTransfer->value,
        'name' => 'Bin transfers',
        'steps' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(['steps' => 'Add at least one approval step.']);
});

it('refuses escalation to the same role that approves the step', function () {
    $this->actingAs($this->admin)->postJson('/api/approval-rules', [
        'action' => ApprovalAction::BinTransfer->value,
        'name' => 'Bin transfers',
        'steps' => [['role_id' => $this->manager->id, 'escalate_to_role_id' => $this->manager->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'steps.0.escalate_to_role_id' => 'Escalate to a different role than the one approving the step.',
    ]);
});

it('refuses an approver role from another customer', function () {
    $foreignRole = asCustomer(Customer::factory()->create(), fn () => Role::factory()->create());

    $this->actingAs($this->admin)->postJson('/api/approval-rules', [
        'action' => ApprovalAction::BinTransfer->value,
        'name' => 'Bin transfers',
        'steps' => [['role_id' => $foreignRole->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors('steps.0.role_id');
});

it('creates a rule with ordered steps at version 1', function () {
    $this->actingAs($this->admin)->postJson('/api/approval-rules', [
        'action' => ApprovalAction::BinTransfer->value,
        'name' => 'Bin transfers',
        'auto_approve_max_quantity' => '10',
        'steps' => [
            ['role_id' => $this->teamLeader->id, 'sla_minutes' => 240],
            ['role_id' => $this->manager->id, 'escalate_to_role_id' => $this->teamLeader->id],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.auto_approve_max_quantity', '10.0000')
        ->assertJsonPath('data.steps.0.role_id', $this->teamLeader->id)
        ->assertJsonPath('data.steps.1.sequence', 2);

    $this->assertDatabaseHas('audit_logs', ['event' => 'approval_rule.created', 'user_id' => $this->admin->id]);
    $this->assertDatabaseHas('audit_logs', ['event' => 'approval_rule.steps_changed', 'user_id' => $this->admin->id]);
});

it('refuses a second rule for the same action', function () {
    asCustomer($this->admin->customer, fn () => ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer]));

    $this->actingAs($this->admin)->postJson('/api/approval-rules', [
        'action' => ApprovalAction::BinTransfer->value,
        'name' => 'Again',
        'steps' => [['role_id' => $this->manager->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['action' => 'This action already has an approval rule.']);
});

it('bumps the version and audits the steps when they change', function () {
    $rule = asCustomer($this->admin->customer, function () {
        $rule = ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer]);
        $rule->steps()->create(['sequence' => 1, 'role_id' => $this->teamLeader->id]);

        return $rule;
    });

    $this->actingAs($this->admin)->putJson("/api/approval-rules/{$rule->id}", [
        'name' => $rule->name,
        'steps' => [['role_id' => $this->manager->id]],
    ])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.steps.0.role_id', $this->manager->id);

    $this->assertDatabaseHas('audit_logs', ['event' => 'approval_rule.steps_changed', 'auditable_id' => $rule->id]);
});

it('keeps the version when nothing changes', function () {
    $rule = asCustomer($this->admin->customer, function () {
        $rule = ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer]);
        $rule->steps()->create(['sequence' => 1, 'role_id' => $this->teamLeader->id]);

        return $rule;
    });

    $this->actingAs($this->admin)->putJson("/api/approval-rules/{$rule->id}", [
        'name' => $rule->name,
        'is_active' => true,
        'steps' => [['role_id' => $this->teamLeader->id]],
    ])->assertOk()->assertJsonPath('data.version', 1);
});

it('does not let an existing rule change its action', function () {
    $rule = asCustomer($this->admin->customer, fn () => ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer]));

    $this->actingAs($this->admin)->putJson("/api/approval-rules/{$rule->id}", [
        'action' => ApprovalAction::StockRequest->value,
        'name' => $rule->name,
        'steps' => [['role_id' => $this->manager->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['action' => 'The action of an existing rule cannot be changed.']);
});

it('returns 403 when a viewer tries to change a rule', function () {
    $viewer = userWithPermissions([Permission::ApprovalRulesView], $this->admin->customer);
    $rule = asCustomer($this->admin->customer, fn () => ApprovalRule::factory()->create());

    $this->actingAs($viewer)->deleteJson("/api/approval-rules/{$rule->id}")->assertForbidden();
});

it('creates a starter rule for each action that has none, leaving existing rules alone', function () {
    $existing = asCustomer($this->admin->customer, fn () => ApprovalRule::factory()->create([
        'action' => ApprovalAction::BinTransfer,
        'is_active' => false,
    ]));

    $this->actingAs($this->admin)->postJson('/api/approval-rules/starter', ['role_id' => $this->manager->id])
        ->assertOk()
        ->assertJsonCount(count(ApprovalAction::cases()) - 1, 'data');

    $rules = asCustomer($this->admin->customer, fn () => ApprovalRule::query()->with('steps')->get()->keyBy(fn ($rule) => $rule->action->value));

    expect($rules)->toHaveCount(count(ApprovalAction::cases()))
        ->and($rules[ApprovalAction::BinTransfer->value]->is_active)->toBeFalse()
        ->and($rules[ApprovalAction::BinTransfer->value]->version)->toBe($existing->version);

    $starter = $rules[ApprovalAction::StockRequest->value];
    expect($starter->is_active)->toBeTrue()
        ->and($starter->auto_approve_max_quantity)->toBeNull()
        ->and($starter->auto_approve_max_value)->toBeNull()
        ->and($starter->steps->pluck('role_id')->all())->toBe([$this->manager->id]);
});

it('refuses starter rules without manage permission or with another customer\'s role', function () {
    $this->actingAs(userWithPermissions([Permission::ApprovalRulesView]))
        ->postJson('/api/approval-rules/starter', ['role_id' => $this->manager->id])
        ->assertForbidden();

    $foreignRole = asCustomer(Customer::factory()->create(), fn () => Role::factory()->create());

    $this->actingAs($this->admin)->postJson('/api/approval-rules/starter', ['role_id' => $foreignRole->id])
        ->assertUnprocessable()->assertJsonValidationErrors('role_id');
});
