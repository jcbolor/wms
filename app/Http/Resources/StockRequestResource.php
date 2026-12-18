<?php

namespace App\Http\Resources;

use App\Enums\ReservationStatus;
use App\Models\DeliveryShortfall;
use App\Models\StockRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockRequest
 */
class StockRequestResource extends JsonResource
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
            'request_no' => $this->request_no,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse->only(['id', 'code', 'name'])),
            'store' => $this->whenLoaded('store', fn () => $this->store->only(['id', 'code', 'name', 'address'])),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'needed_by' => $this->needed_by?->toDateString(),
            'notes' => $this->notes,
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester->only(['id', 'name'])),
            'backorder_of' => $this->whenLoaded('backorderOf', fn () => $this->backorderOf?->only(['id', 'request_no'])),
            'backorders' => $this->whenLoaded('backorders', fn () => $this->backorders->map(fn ($backorder) => [
                'id' => $backorder->id,
                'request_no' => $backorder->request_no,
                'status' => $backorder->status->value,
                'status_label' => $backorder->status->label(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'allocated_at' => $this->allocated_at?->toIso8601String(),
            'picked_at' => $this->picked_at?->toIso8601String(),
            'packed_at' => $this->packed_at?->toIso8601String(),
            'dispatched_at' => $this->dispatched_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'lines_count' => $this->whenCounted('lines'),
            'approval' => $this->whenLoaded('approvalRequest', fn () => $this->approvalRequest ? new ApprovalRequestResource($this->approvalRequest) : null),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'sku' => ['id' => $line->sku->id, 'code' => $line->sku->code, 'description' => $line->sku->description(), 'unit' => $line->sku->baseUnit?->code],
                'quantity' => $line->quantity,
                'allocated_quantity' => $line->allocated_quantity,
                'picked_quantity' => $line->picked_quantity,
                'packed_quantity' => $line->packed_quantity,
                'picks' => $line->relationLoaded('reservations') ? $line->reservations
                    ->whereIn('status', [ReservationStatus::Allocated, ReservationStatus::Consumed])
                    ->map(fn ($pick) => [
                        'id' => $pick->id,
                        'location' => $pick->location?->only(['id', 'code', 'zone']),
                        'lot_no' => $pick->lot?->lot_no,
                        'quantity' => $pick->quantity,
                        'done' => $pick->status === ReservationStatus::Consumed,
                    ])->sortBy(fn ($pick) => $pick['location']['code'] ?? '')->values() : [],
            ])->values()),
            'packages' => $this->whenLoaded('packages', fn () => $this->packages->map(fn ($package) => [
                'id' => $package->id,
                'package_no' => $package->package_no,
                'status' => $package->status->value,
                'status_label' => $package->status->label(),
                'packed_by' => $package->packer?->only(['id', 'name']),
                'verified_by' => $package->verifier?->only(['id', 'name']),
                'received_by' => $package->receiver?->only(['id', 'name']),
                'received_at' => $package->received_at?->toIso8601String(),
                'receive_note' => $package->receive_note,
                'items' => $package->items->map(fn ($item) => [
                    'id' => $item->id,
                    'sku' => ['id' => $item->sku->id, 'code' => $item->sku->code],
                    'quantity' => $item->quantity,
                    'received_quantity' => $item->received_quantity,
                    'shortfall_id' => $item->delivery_shortfall_id,
                ])->values(),
            ])->values()),
            'shortfalls' => $this->whenLoaded('shortfalls', fn () => $this->shortfalls->map(fn (DeliveryShortfall $shortfall) => [
                'id' => $shortfall->id,
                'status' => $shortfall->status->value,
                'status_label' => $shortfall->status->label(),
                'resend' => $shortfall->resend,
                'note' => $shortfall->note,
                'requested_by' => $shortfall->requester?->only(['id', 'name']),
                'created_at' => $shortfall->created_at?->toIso8601String(),
                'posted_at' => $shortfall->posted_at?->toIso8601String(),
                'resend_request' => $shortfall->resendRequest?->only(['id', 'request_no']),
                'items' => $shortfall->items->map(fn ($item) => [
                    'sku' => ['id' => $item->sku->id, 'code' => $item->sku->code],
                    'missing' => DeliveryShortfall::missingOf($item),
                ])->values(),
                'approval' => $shortfall->approvalRequest ? new ApprovalRequestResource($shortfall->approvalRequest) : null,
            ])->values()),
            'dispatch' => $this->whenLoaded('dispatch', fn () => $this->dispatch ? [
                'dispatch_no' => $this->dispatch->dispatch_no,
                'driver_name' => $this->dispatch->driver_name,
                'vehicle_plate' => $this->dispatch->vehicle_plate,
                'helper_name' => $this->dispatch->helper_name,
                'dispatched_by' => $this->dispatch->dispatcher?->only(['id', 'name']),
                'dispatched_at' => $this->dispatch->dispatched_at?->toIso8601String(),
            ] : null),
        ];
    }
}
