<?php

namespace App\Exceptions;

use App\Enums\ApprovalAction;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown when an action needs an approval decision but the customer has no active rule for it.
 * The action is refused rather than let through unapproved.
 */
class ApprovalRuleMissing extends RuntimeException
{
    public function __construct(public readonly ApprovalAction $action)
    {
        parent::__construct("No active approval rule is set up for {$action->label()}. Set one up under Approval rules.");
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
