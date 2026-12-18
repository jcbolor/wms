<?php

namespace App\Models;

use App\Enums\ApprovalAction;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\ApprovalRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Who must approve one kind of warehouse action for a customer, and below which
 * quantity or value it is approved automatically.
 *
 * `version` goes up on every change, so a request can record the exact rule it was decided under.
 */
#[Fillable(['action', 'name', 'is_active', 'auto_approve_max_quantity', 'auto_approve_max_value'])]
class ApprovalRule extends Model
{
    /** @use HasFactory<ApprovalRuleFactory> */
    use Auditable, BelongsToCustomer, HasFactory;

    /**
     * Mirrors the column defaults, so a rule is complete before it is saved.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'version' => 1,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
            'is_active' => 'boolean',
            'auto_approve_max_quantity' => 'decimal:4',
            'auto_approve_max_value' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    /**
     * @return HasMany<ApprovalRuleStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRuleStep::class)->orderBy('sequence');
    }
}
