<?php

namespace App\Http\Resources;

use App\Models\TransferRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TransferRequest
 */
class TransferRequestResource extends JsonResource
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
            'transfer_no' => $this->transfer_no,
            'warehouse_id' => $this->warehouse_id,
            'from' => $this->whenLoaded('fromLocation', fn () => $this->fromLocation->only(['id', 'code'])),
            'to' => $this->whenLoaded('toLocation', fn () => $this->toLocation->only(['id', 'code'])),
            'sku' => $this->whenLoaded('sku', fn () => ['id' => $this->sku->id, 'code' => $this->sku->code, 'description' => $this->sku->description()]),
            'lot_no' => $this->whenLoaded('lot', fn () => $this->lot?->lot_no),
            'lot_id' => $this->lot_id,
            'quantity' => $this->quantity,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'note' => $this->note,
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester->only(['id', 'name'])),
            'performed_by' => $this->whenLoaded('performer', fn () => $this->performer?->only(['id', 'name'])),
            'performed_at' => $this->performed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'approval' => $this->whenLoaded('approvalRequest', fn () => $this->approvalRequest ? new ApprovalRequestResource($this->approvalRequest) : null),
        ];
    }
}
