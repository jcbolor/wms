<?php

namespace App\Http\Resources;

use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Receipt
 */
class ReceiptResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * While a receipt waits for its independent check, the receiver's counts are hidden from
     * everyone but the receiver, so the check stays blind. Costs need the costs permission.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $blind = $this->status === ReceiptStatus::Counted && $request->user()?->id !== $this->received_by;
        $showCosts = $request->user()?->can(Permission::CostsView->value) ?? false;

        return [
            'id' => $this->id,
            'receipt_no' => $this->receipt_no,
            'warehouse' => $this->whenLoaded('warehouse', fn () => ['id' => $this->warehouse->id, 'code' => $this->warehouse->code, 'name' => $this->warehouse->name]),
            'reference' => $this->reference,
            'supplier_id' => $this->supplier_id,
            'supplier_name' => $this->supplier_name,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'notes' => $this->notes,
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver?->only(['id', 'name'])),
            'received_at' => $this->received_at?->toIso8601String(),
            'checked_by' => $this->whenLoaded('checker', fn () => $this->checker?->only(['id', 'name'])),
            'checked_at' => $this->checked_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'lines_count' => $this->whenCounted('lines'),
            'approval' => $this->whenLoaded('approvalRequest', fn () => $this->approvalRequest ? new ApprovalRequestResource($this->approvalRequest) : null),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'sku_id' => $line->sku_id,
                'sku_code' => $line->sku->code,
                'sku_description' => $line->sku->description(),
                'uom_id' => $line->uom_id,
                'unit' => $line->unit->code,
                'factor' => $line->factor,
                'track_lot' => $line->sku->track_lot,
                'track_expiry' => $line->sku->track_expiry,
                'expected_quantity' => $line->expected_quantity,
                'received_quantity' => $blind ? null : $line->received_quantity,
                'checked_quantity' => $line->checked_quantity,
                'rejected_quantity' => $line->rejected_quantity,
                'reject_reason' => $line->reject_reason,
                'lot_no' => $line->lot_no,
                'expiry_date' => $line->expiry_date?->toDateString(),
                'unit_cost' => $showCosts ? $line->unit_cost : null,
            ])->values()),
        ];
    }
}
