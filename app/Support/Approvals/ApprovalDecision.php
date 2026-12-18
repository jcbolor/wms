<?php

namespace App\Support\Approvals;

use App\Models\ApprovalRule;
use App\Models\ApprovalRuleStep;
use Illuminate\Support\Collection;

/**
 * The outcome of checking an action against its approval rule.
 */
final readonly class ApprovalDecision
{
    /**
     * @param  Collection<int, ApprovalRuleStep>  $steps  The steps still required, in order; empty when auto-approved.
     */
    public function __construct(
        public ApprovalRule $rule,
        public bool $autoApproved,
        public Collection $steps,
    ) {}

    /**
     * The rule version the decision was made under, to store on the request.
     */
    public function ruleVersion(): int
    {
        return $this->rule->version;
    }
}
