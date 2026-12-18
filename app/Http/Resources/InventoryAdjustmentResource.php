<?php

namespace App\Http\Resources;

use App\Models\InventoryAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InventoryAdjustment
 */
class InventoryAdjustmentResource extends JsonResource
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
            'adjustment_no' => $this->adjustment_no,
            'kind' => $this->kind,
            'location' => $this->whenLoaded('location', fn () => $this->location->only(['id', 'code'])),
            'sku' => $this->whenLoaded('sku', fn () => ['id' => $this->sku->id, 'code' => $this->sku->code, 'description' => $this->sku->description()]),
            'lot_no' => $this->whenLoaded('lot', fn () => $this->lot?->lot_no),
            'from_status' => $this->from_status?->value,
            'from_status_label' => $this->from_status?->label(),
            'to_status' => $this->to_status->value,
            'to_status_label' => $this->to_status->label(),
            'quantity' => $this->quantity,
            'reason' => $this->whenLoaded('reason', fn () => $this->reason->name),
            'note' => $this->note,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester->only(['id', 'name'])),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'approval' => $this->whenLoaded('approvalRequest', fn () => $this->approvalRequest ? new ApprovalRequestResource($this->approvalRequest) : null),
        ];
    }
}
