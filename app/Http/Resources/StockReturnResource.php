<?php

namespace App\Http\Resources;

use App\Models\StockReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockReturn
 */
class StockReturnResource extends JsonResource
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
            'return_no' => $this->return_no,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse->only(['id', 'code', 'name'])),
            'store' => $this->whenLoaded('store', fn () => $this->store->only(['id', 'code', 'name'])),
            'stock_request_no' => $this->whenLoaded('stockRequest', fn () => $this->stockRequest?->request_no),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'notes' => $this->notes,
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver->only(['id', 'name'])),
            'received_at' => $this->received_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'lines_count' => $this->whenCounted('lines'),
            'approval' => $this->whenLoaded('approvalRequest', fn () => $this->approvalRequest ? new ApprovalRequestResource($this->approvalRequest) : null),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'sku' => ['id' => $line->sku->id, 'code' => $line->sku->code, 'description' => $line->sku->description()],
                'quantity' => $line->quantity,
                'condition_note' => $line->condition_note,
                'disposition' => $line->disposition?->value,
                'disposition_label' => $line->disposition?->label(),
            ])->values()),
        ];
    }
}
