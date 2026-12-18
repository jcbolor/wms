<?php

namespace App\Http\Resources;

use App\Enums\CycleCountStatus;
use App\Enums\Permission;
use App\Models\CycleCount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CycleCount
 */
class CycleCountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * The count is blind: system quantities and variances appear only once counting is over,
     * or to people who plan counts. During the recount, lines that differ are flagged without
     * saying by how much.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $countingOver = in_array($this->status, [CycleCountStatus::PendingApproval, CycleCountStatus::Posted], true);
        $reveal = $countingOver || ($request->user()?->can(Permission::CountsManage->value) ?? false);

        return [
            'id' => $this->id,
            'count_no' => $this->count_no,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse->only(['id', 'code', 'name'])),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'note' => $this->note,
            'counted_by' => $this->whenLoaded('counter', fn () => $this->counter?->only(['id', 'name'])),
            'counted_at' => $this->counted_at?->toIso8601String(),
            'recounted_by' => $this->whenLoaded('recounter', fn () => $this->recounter?->only(['id', 'name'])),
            'recounted_at' => $this->recounted_at?->toIso8601String(),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'lines_count' => $this->whenCounted('lines'),
            'approval' => $this->whenLoaded('approvalRequest', fn () => $this->approvalRequest ? new ApprovalRequestResource($this->approvalRequest) : null),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'location' => $line->location->only(['id', 'code']),
                'sku' => ['id' => $line->sku->id, 'code' => $line->sku->code, 'description' => $line->sku->description(), 'unit' => $line->sku->baseUnit?->code],
                'lot_no' => $line->lot?->lot_no,
                'counted_quantity' => $line->counted_quantity,
                'recount_quantity' => $line->recount_quantity,
                'needs_recount' => $this->status === CycleCountStatus::Recount && $line->counted_quantity !== null && bccomp($line->variance(), '0', 4) !== 0,
                'system_quantity' => $reveal ? $line->system_quantity : null,
                'variance' => $reveal && $line->counted_quantity !== null ? $line->variance() : null,
            ])->values()),
        ];
    }
}
