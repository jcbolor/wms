<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\ApprovalRuleStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sequence', 'role_id', 'sla_minutes', 'escalate_to_role_id'])]
class ApprovalRuleStep extends Model
{
    /** @use HasFactory<ApprovalRuleStepFactory> */
    use BelongsToCustomer, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'sla_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApprovalRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(ApprovalRule::class, 'approval_rule_id');
    }

    /**
     * The role whose members approve this step.
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * The role that takes over once the step's time limit passes.
     *
     * @return BelongsTo<Role, $this>
     */
    public function escalateToRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'escalate_to_role_id');
    }
}
