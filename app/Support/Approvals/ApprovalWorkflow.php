<?php

namespace App\Support\Approvals;

use App\Contracts\Approvable;
use App\Enums\ApprovalStatus;
use App\Exceptions\ApprovalRuleMissing;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Runs approval requests: submit, decide step by step, and tell the subject the outcome.
 */
class ApprovalWorkflow
{
    public function __construct(
        private ApprovalEngine $engine,
        private AuditLogger $auditLogger,
        private ApprovalNotifier $notifier,
    ) {}

    /**
     * Submit something for approval. Within the rule's limits it is approved at once.
     *
     * @param  Approvable&Model  $subject
     *
     * @throws ApprovalRuleMissing
     */
    public function submit(Approvable $subject, User $requester): ApprovalRequest
    {
        return DB::transaction(function () use ($subject, $requester): ApprovalRequest {
            $decision = $this->engine->evaluate($subject->approvalAction(), $subject->approvalQuantity(), $subject->approvalValue());

            $request = ApprovalRequest::create([
                'action' => $subject->approvalAction(),
                'approvable_type' => $subject->getMorphClass(),
                'approvable_id' => $subject->getKey(),
                'requested_by' => $requester->id,
                'approval_rule_id' => $decision->rule->id,
                'rule_version' => $decision->ruleVersion(),
                'steps' => $decision->rule->steps->map(fn ($step) => [
                    'sequence' => $step->sequence,
                    'role_id' => $step->role_id,
                    'role_name' => $step->role->name,
                    'sla_minutes' => $step->sla_minutes,
                    'escalate_to_role_id' => $step->escalate_to_role_id,
                ])->values()->all(),
                'status' => $decision->autoApproved ? ApprovalStatus::AutoApproved : ApprovalStatus::Pending,
                'current_step' => 1,
                'step_started_at' => now(),
                'quantity' => $subject->approvalQuantity(),
                'value' => $subject->approvalValue(),
                'summary' => $subject->approvalSummary(),
                'decided_at' => $decision->autoApproved ? now() : null,
            ]);

            $this->auditLogger->record('approval.submitted', $request->customer_id, $subject, [], [
                'action' => $request->action->value,
                'status' => $request->status->value,
                'rule_version' => $request->rule_version,
            ]);

            if ($decision->autoApproved) {
                $subject->approvalGranted($request);
            } else {
                $this->notifier->stepWaiting($request);
            }

            return $request;
        });
    }

    /**
     * Whether a user may decide the request's current step right now.
     *
     * @param  list<int>|null  $roleIds  The user's role ids, when checking many requests at once.
     */
    public function canDecide(User $user, ApprovalRequest $request, ?array $roleIds = null): bool
    {
        $step = $request->currentStep();

        if ($request->status !== ApprovalStatus::Pending || $step === null) {
            return false;
        }

        $earlier = $request->decisions->where('decision', 'approved')->pluck('user_id')->all();

        return $this->engine->canApproveStep($user, $request->requested_by, $step, $earlier, approverRoleIds: $roleIds)
            || ($request->isOverdue() && $this->engine->canApproveStep($user, $request->requested_by, $step, $earlier, escalated: true, approverRoleIds: $roleIds));
    }

    /**
     * Approve or reject the current step.
     *
     * @throws ValidationException
     */
    public function decide(ApprovalRequest $request, User $user, bool $approve, ?string $comment = null): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $user, $approve, $comment): ApprovalRequest {
            $request = ApprovalRequest::query()->with('decisions')->lockForUpdate()->findOrFail($request->id);

            if (! $this->canDecide($user, $request)) {
                throw ValidationException::withMessages(['approval' => 'You cannot decide this request: it is not waiting for you, or you raised it or approved an earlier step.']);
            }

            $step = $request->currentStep();
            $escalated = ! $this->engine->canApproveStep($user, $request->requested_by, $step, $request->decisions->where('decision', 'approved')->pluck('user_id')->all());

            $request->decisions()->create([
                'step' => $request->current_step,
                'user_id' => $user->id,
                'decision' => $approve ? 'approved' : 'rejected',
                'escalated' => $escalated,
                'comment' => $comment,
            ]);

            $isLastStep = $request->current_step >= count($request->steps);

            if (! $approve) {
                $request->update(['status' => ApprovalStatus::Rejected, 'decided_at' => now()]);
            } elseif ($isLastStep) {
                $request->update(['status' => ApprovalStatus::Approved, 'decided_at' => now()]);
            } else {
                $request->update(['current_step' => $request->current_step + 1, 'step_started_at' => now()]);
            }

            $this->auditLogger->record('approval.'.($approve ? 'approved' : 'rejected'), $request->customer_id, $request->approvable, [], [
                'step' => $step['sequence'],
                'role' => $step['role_name'] ?? null,
                'escalated' => $escalated,
                'comment' => $comment,
            ]);

            /** @var Approvable $subject */
            $subject = $request->approvable;
            if ($request->status === ApprovalStatus::Approved) {
                $subject->approvalGranted($request);
            } elseif ($request->status === ApprovalStatus::Rejected) {
                $subject->approvalRejected($request);
            }

            $request->status === ApprovalStatus::Pending
                ? $this->notifier->stepWaiting($request)
                : $this->notifier->decided($request);

            return $request->fresh(['decisions.user', 'requester']);
        });
    }

    /**
     * Pending requests the user can decide now, oldest first.
     *
     * @return Collection<int, ApprovalRequest>
     */
    public function inboxFor(User $user): Collection
    {
        // Read once, not once for every pending request.
        $roleIds = $user->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all();

        return ApprovalRequest::query()
            ->where('status', ApprovalStatus::Pending)
            ->with(['decisions', 'requester'])
            ->orderBy('id')
            ->get()
            ->filter(fn (ApprovalRequest $request) => $this->canDecide($user, $request, $roleIds))
            ->values();
    }
}
