<?php

namespace App\Support\Approvals;

use App\Enums\ApprovalAction;
use App\Exceptions\ApprovalRuleMissing;
use App\Models\ApprovalRule;
use App\Models\ApprovalRuleStep;
use App\Models\User;

class ApprovalEngine
{
    /**
     * Decide whether an action is approved automatically or which steps it must pass.
     *
     * It is auto-approved only when the rule sets at least one limit and the action is within
     * every limit the rule sets. A value limit with no value given counts as not met.
     *
     * @param  numeric-string|int|float  $quantity
     * @param  numeric-string|int|float|null  $value
     *
     * @throws ApprovalRuleMissing
     */
    public function evaluate(ApprovalAction $action, string|int|float $quantity, string|int|float|null $value = null): ApprovalDecision
    {
        $rule = ApprovalRule::query()
            ->where('action', $action)
            ->where('is_active', true)
            ->with('steps.role')
            ->first() ?? throw new ApprovalRuleMissing($action);

        $quantityLimit = $rule->auto_approve_max_quantity;
        $valueLimit = $rule->auto_approve_max_value;

        $withinQuantity = $quantityLimit === null || bccomp((string) $quantity, $quantityLimit, 4) <= 0;
        $withinValue = $valueLimit === null || ($value !== null && bccomp((string) $value, $valueLimit, 2) <= 0);
        $hasLimit = $quantityLimit !== null || $valueLimit !== null;

        $autoApproved = $hasLimit && $withinQuantity && $withinValue;

        return new ApprovalDecision($rule, $autoApproved, $autoApproved ? collect() : $rule->steps);
    }

    /**
     * Whether a user may approve a step of someone's request.
     *
     * Separation of duties: nobody approves their own request, and one person cannot approve
     * two steps of the same request, even when they hold both roles.
     *
     * @param  list<int>  $earlierApproverIds  Users who approved earlier steps of this request.
     */
    public function canApprove(
        User $approver,
        int $requesterId,
        ApprovalRuleStep $step,
        array $earlierApproverIds = [],
        bool $escalated = false,
    ): bool {
        return $this->canApproveStep($approver, $requesterId, [
            'role_id' => $step->role_id,
            'escalate_to_role_id' => $step->escalate_to_role_id,
        ], $earlierApproverIds, $escalated);
    }

    /**
     * The same check against a step frozen on an approval request.
     *
     * @param  array{role_id: int, escalate_to_role_id?: int|null}  $step
     * @param  list<int>  $earlierApproverIds
     * @param  list<int>|null  $approverRoleIds  The approver's role ids when the caller already read them
     *                                           (checking many requests at once); otherwise looked up here.
     */
    public function canApproveStep(User $approver, int $requesterId, array $step, array $earlierApproverIds = [], bool $escalated = false, ?array $approverRoleIds = null): bool
    {
        if (! $approver->is_active || $approver->getKey() === $requesterId) {
            return false;
        }

        if (in_array($approver->getKey(), $earlierApproverIds, true)) {
            return false;
        }

        $roleId = $escalated ? ($step['escalate_to_role_id'] ?? null) : $step['role_id'];

        if ($roleId === null) {
            return false;
        }

        return $approverRoleIds !== null
            ? in_array((int) $roleId, $approverRoleIds, true)
            : $approver->roles()->whereKey($roleId)->exists();
    }
}
