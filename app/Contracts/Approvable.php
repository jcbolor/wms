<?php

namespace App\Contracts;

use App\Enums\ApprovalAction;
use App\Models\ApprovalRequest;

/**
 * Something that goes through an approval rule before it takes effect.
 */
interface Approvable
{
    public function approvalAction(): ApprovalAction;

    /**
     * The quantity compared against the rule's auto-approve limit.
     *
     * @return numeric-string
     */
    public function approvalQuantity(): string;

    /**
     * The stock value compared against the rule's value limit, or null when unknown.
     *
     * @return numeric-string|null
     */
    public function approvalValue(): ?string;

    /**
     * One line shown in the approvals inbox, e.g. "TRF-000012 · 6 × EYE-BLK, A-01-02 → B-03-01".
     */
    public function approvalSummary(): string;

    /**
     * Called once, when the last step approves (or the rule approves automatically).
     */
    public function approvalGranted(ApprovalRequest $request): void;

    /**
     * Called once, when any step rejects.
     */
    public function approvalRejected(ApprovalRequest $request): void;
}
