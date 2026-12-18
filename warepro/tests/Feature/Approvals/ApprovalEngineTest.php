<?php

use App\Enums\ApprovalAction;
use App\Exceptions\ApprovalRuleMissing;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Support\Approvals\ApprovalEngine;

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->engine = app(ApprovalEngine::class);
});

/**
 * @param  array<string, mixed>  $limits
 */
function binTransferRule(Customer $customer, array $limits = []): ApprovalRule
{
    return asCustomer($customer, function () use ($limits) {
        $rule = ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer, ...$limits]);
        $rule->steps()->create(['sequence' => 1, 'role_id' => Role::factory()->create()->id]);

        return $rule;
    });
}

it('refuses to decide when no active rule exists', function (bool $ruleExistsButInactive) {
    if ($ruleExistsButInactive) {
        asCustomer($this->customer, fn () => ApprovalRule::factory()->inactive()->create(['action' => ApprovalAction::BinTransfer]));
    }

    asCustomer($this->customer, fn () => $this->engine->evaluate(ApprovalAction::BinTransfer, 1));
})->with(['no rule' => false, 'inactive rule' => true])->throws(ApprovalRuleMissing::class);

it('decides auto-approval from the rule limits', function (array $limits, string $quantity, ?string $value, bool $autoApproved) {
    binTransferRule($this->customer, $limits);

    $decision = asCustomer($this->customer, fn () => $this->engine->evaluate(ApprovalAction::BinTransfer, $quantity, $value));

    expect($decision->autoApproved)->toBe($autoApproved)
        ->and($decision->steps)->toHaveCount($autoApproved ? 0 : 1);
})->with([
    'no limits always needs approval' => [[], '1', '1', false],
    'at the quantity limit' => [['auto_approve_max_quantity' => '10'], '10', null, true],
    'over the quantity limit' => [['auto_approve_max_quantity' => '10'], '10.0001', null, false],
    'value limit with no value given' => [['auto_approve_max_value' => '5000'], '1', null, false],
    'within both limits' => [['auto_approve_max_quantity' => '10', 'auto_approve_max_value' => '5000'], '5', '4999.99', true],
    'within quantity but over value' => [['auto_approve_max_quantity' => '10', 'auto_approve_max_value' => '5000'], '5', '5000.01', false],
]);

it('records the rule version the decision was made under', function () {
    $rule = binTransferRule($this->customer);
    $rule->forceFill(['version' => 4])->saveQuietly();

    $decision = asCustomer($this->customer, fn () => $this->engine->evaluate(ApprovalAction::BinTransfer, 1));

    expect($decision->ruleVersion())->toBe(4);
});

describe('who may approve a step', function () {
    beforeEach(function () {
        $rule = binTransferRule($this->customer);
        $this->step = asCustomer($this->customer, fn () => $rule->steps()->with('role')->first());
        $this->approver = User::factory()->for($this->customer)->create();
        $this->approver->roles()->attach($this->step->role_id);
        $this->requester = User::factory()->for($this->customer)->create();
    });

    it('allows a member of the step\'s role', function () {
        expect(asCustomer($this->customer, fn () => $this->engine->canApprove($this->approver, $this->requester->id, $this->step)))->toBeTrue();
    });

    it('refuses someone without the step\'s role', function () {
        expect(asCustomer($this->customer, fn () => $this->engine->canApprove($this->requester, $this->approver->id, $this->step)))->toBeFalse();
    });

    it('refuses approving your own request, even with the role', function () {
        expect(asCustomer($this->customer, fn () => $this->engine->canApprove($this->approver, $this->approver->id, $this->step)))->toBeFalse();
    });

    it('refuses a second step by someone who approved an earlier one', function () {
        expect(asCustomer($this->customer, fn () => $this->engine->canApprove($this->approver, $this->requester->id, $this->step, [$this->approver->id])))->toBeFalse();
    });

    it('refuses a deactivated approver', function () {
        $this->approver->update(['is_active' => false]);

        expect(asCustomer($this->customer, fn () => $this->engine->canApprove($this->approver, $this->requester->id, $this->step)))->toBeFalse();
    });

    it('hands an escalated step to the escalation role', function () {
        $escalationRole = asCustomer($this->customer, fn () => Role::factory()->create());
        asCustomer($this->customer, fn () => $this->step->update(['escalate_to_role_id' => $escalationRole->id]));
        $this->requester->roles()->attach($escalationRole);
        $outsider = User::factory()->for($this->customer)->create();

        expect(asCustomer($this->customer, fn () => $this->engine->canApprove($this->requester, $outsider->id, $this->step, escalated: true)))->toBeTrue()
            ->and(asCustomer($this->customer, fn () => $this->engine->canApprove($this->approver, $outsider->id, $this->step, escalated: true)))->toBeFalse();
    });
});
