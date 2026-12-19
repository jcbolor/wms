<?php

namespace App\Support\Approvals;

use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\ApprovalDecided;
use App\Notifications\ApprovalWaiting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the people an approval request is waiting for, and its requester once it is decided:
 * by email when the company has email notifications on, and by push on devices where the
 * person turned notifications on.
 */
class ApprovalNotifier
{
    /**
     * Where each kind of document opens in the app; mirrors resources/js/lib/approvables.js.
     *
     * @var array<string, string>
     */
    private const PATHS = [
        'receipt' => '/inbound/receipts/{id}',
        'cycle_count' => '/inventory/counts/{id}',
        'stock_request' => '/outbound/requests/{id}',
        'transfer_request' => '/inventory/transfers',
        'inventory_adjustment' => '/inventory/adjustments',
        'stock_return' => '/returns',
    ];

    /**
     * Tell everyone who can decide the current step that it is waiting for them.
     */
    public function stepWaiting(ApprovalRequest $request): void
    {
        $step = $request->currentStep();

        if ($request->status !== ApprovalStatus::Pending || $step === null) {
            return;
        }

        $this->notifyRole($request, $step['role_id'], overdue: false);
    }

    /**
     * Tell the escalation role that the current step ran past its time limit.
     *
     * @return bool whether the step has an escalation role to tell
     */
    public function stepOverdue(ApprovalRequest $request): bool
    {
        $roleId = $request->currentStep()['escalate_to_role_id'] ?? null;

        if ($roleId === null) {
            return false;
        }

        $this->notifyRole($request, $roleId, overdue: true);

        return true;
    }

    /**
     * Tell the requester their request was approved or rejected by someone.
     */
    public function decided(ApprovalRequest $request): void
    {
        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            return;
        }

        $requester = User::query()->whereKey($request->requested_by)->where('is_active', true)->first();
        if ($requester === null) {
            return;
        }

        $lastDecision = $request->decisions()->with('user')->reorder('id', 'desc')->first();

        $requester->notify(new ApprovalDecided(
            $request->action->label(),
            $request->summary,
            $request->status === ApprovalStatus::Approved,
            $lastDecision?->user?->name,
            $lastDecision?->comment,
            $this->pathTo($request),
            $this->emailsOn($request),
        ));
    }

    private function pathTo(ApprovalRequest $request): string
    {
        // A shortfall is settled on its stock request's page.
        if ($request->approvable_type === 'delivery_shortfall') {
            return "/outbound/requests/{$request->loadMissing('approvable')->approvable->stock_request_id}";
        }

        return str_replace('{id}', (string) $request->approvable_id, self::PATHS[$request->approvable_type] ?? '/approvals');
    }

    private function notifyRole(ApprovalRequest $request, int $roleId, bool $overdue): void
    {
        $recipients = $this->roleMembers($request, $roleId);
        if ($recipients->isEmpty()) {
            return;
        }

        $step = $request->currentStep();
        $stepCount = count($request->steps);

        Notification::send($recipients, new ApprovalWaiting(
            $request->action->label(),
            $request->summary,
            $request->loadMissing('requester')->requester?->name ?? 'someone',
            ($stepCount > 1 ? "step {$step['sequence']} of {$stepCount}, " : '').($step['role_name'] ?? 'approval'),
            $overdue,
            $this->emailsOn($request),
        ));
    }

    /**
     * Active members of the role who may decide this request: never the requester, nor
     * anyone who approved an earlier step.
     *
     * @return Collection<int, User>
     */
    private function roleMembers(ApprovalRequest $request, int $roleId): Collection
    {
        $earlierApprovers = $request->decisions()->where('decision', 'approved')->pluck('user_id');

        return User::query()
            ->where('customer_id', $request->customer_id)
            ->where('is_active', true)
            ->whereKeyNot($request->requested_by)
            ->whereNotIn('id', $earlierApprovers)
            ->whereHas('roles', fn ($query) => $query->withoutGlobalScopes()->whereKey($roleId))
            ->get();
    }

    private function emailsOn(ApprovalRequest $request): bool
    {
        return (bool) Customer::query()->findOrFail($request->customer_id)->setting('email_notifications');
    }
}
