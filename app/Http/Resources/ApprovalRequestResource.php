<?php

namespace App\Http\Resources;

use App\Models\ApprovalRequest;
use App\Models\DeliveryShortfall;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalRequest
 */
class ApprovalRequestResource extends JsonResource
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
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'summary' => $this->summary,
            'quantity' => $this->quantity,
            'rule_version' => $this->rule_version,
            'current_step' => $this->current_step,
            'steps' => $this->steps,
            'overdue' => $this->isOverdue(),
            'step_started_at' => $this->step_started_at?->toIso8601String(),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester->only(['id', 'name'])),
            'decisions' => $this->whenLoaded('decisions', fn () => $this->decisions->map(fn ($decision) => [
                'step' => $decision->step,
                'decision' => $decision->decision,
                'escalated' => $decision->escalated,
                'comment' => $decision->comment,
                'user' => $decision->relationLoaded('user') ? $decision->user->only(['id', 'name']) : null,
                'created_at' => $decision->created_at?->toIso8601String(),
            ])->values()),
            'approvable_type' => $this->approvable_type,
            'approvable_id' => $this->approvable_id,
            // A shortfall is settled on its stock request's page.
            'stock_request_id' => $this->when($this->approvable_type === 'delivery_shortfall', fn () => DeliveryShortfall::query()->whereKey($this->approvable_id)->value('stock_request_id')),
            'created_at' => $this->created_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
        ];
    }
}
