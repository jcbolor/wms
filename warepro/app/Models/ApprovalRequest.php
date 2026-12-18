<?php

namespace App\Models;

use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One thing waiting for (or decided by) approval, with the rule's steps frozen at submission.
 */
#[Fillable(['action', 'approvable_type', 'approvable_id', 'requested_by', 'approval_rule_id', 'rule_version', 'steps', 'status', 'current_step', 'step_started_at', 'quantity', 'value', 'summary', 'decided_at'])]
class ApprovalRequest extends Model
{
    use BelongsToCustomer;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
            'status' => ApprovalStatus::class,
            'steps' => 'array',
            'current_step' => 'integer',
            'rule_version' => 'integer',
            'step_started_at' => 'datetime',
            'decided_at' => 'datetime',
            'quantity' => 'decimal:4',
            'value' => 'decimal:2',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasMany<ApprovalDecision, $this>
     */
    public function decisions(): HasMany
    {
        return $this->hasMany(ApprovalDecision::class)->orderBy('id');
    }

    /**
     * The frozen step waiting for a decision, if any.
     *
     * @return array{sequence: int, role_id: int, sla_minutes: int|null, escalate_to_role_id: int|null}|null
     */
    public function currentStep(): ?array
    {
        return collect($this->steps)->firstWhere('sequence', $this->current_step);
    }

    /**
     * Whether the current step has passed its time limit, so its escalation role may act.
     */
    public function isOverdue(): bool
    {
        $step = $this->currentStep();

        return $this->status === ApprovalStatus::Pending
            && $step !== null
            && $step['sla_minutes'] !== null
            && $this->step_started_at?->copy()->addMinutes($step['sla_minutes'])->isPast();
    }
}
