<?php

namespace App\Http\Resources;

use App\Models\ApprovalRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalRule
 */
class ApprovalRuleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'action_label' => $this->action->label(),
            'name' => $this->name,
            'is_active' => $this->is_active,
            'auto_approve_max_quantity' => $this->auto_approve_max_quantity,
            'auto_approve_max_value' => $this->auto_approve_max_value,
            'version' => $this->version,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'steps' => $this->whenLoaded('steps', fn () => $this->steps->map(fn ($step) => [
                'id' => $step->id,
                'sequence' => $step->sequence,
                'role_id' => $step->role_id,
                'role_name' => $step->role->name,
                'sla_minutes' => $step->sla_minutes,
                'escalate_to_role_id' => $step->escalate_to_role_id,
                'escalate_to_role_name' => $step->escalateToRole?->name,
            ])->values()),
        ];
    }
}
