<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\RequestStatus;
use App\Enums\StockStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Support\Inventory\AdjustmentPoster;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A correction to stock: a quantity change (kind "quantity", signed) or a move between
 * statuses in place (kind "status", e.g. quarantine → available). Posts once approved.
 */
#[Fillable(['warehouse_id', 'adjustment_no', 'kind', 'location_id', 'sku_id', 'lot_id', 'from_status', 'to_status', 'quantity', 'reason_id', 'note', 'status', 'requested_by'])]
class InventoryAdjustment extends Model implements Approvable
{
    use Auditable, BelongsToCustomer, HasApprovalRequest;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'from_status' => StockStatus::class,
            'to_status' => StockStatus::class,
            'quantity' => 'decimal:4',
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<AdjustmentReason, $this>
     */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(AdjustmentReason::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Sku, $this>
     */
    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    /**
     * @return BelongsTo<Lot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvalAction(): ApprovalAction
    {
        return ApprovalAction::InventoryAdjustment;
    }

    public function approvalQuantity(): string
    {
        return Qty::of(ltrim((string) $this->quantity, '-'));
    }

    public function approvalValue(): ?string
    {
        return app(CostService::class)->valueOf($this->sku_id, (string) $this->quantity);
    }

    public function approvalSummary(): string
    {
        $this->loadMissing(['sku', 'location', 'reason']);

        $what = $this->kind === 'status'
            ? sprintf('%s × %s from %s to %s', Qty::format($this->quantity), $this->sku->code, $this->from_status->label(), $this->to_status->label())
            : sprintf('%s%s × %s', (float) $this->quantity > 0 ? '+' : '', Qty::format($this->quantity), $this->sku->code);

        return "{$this->adjustment_no} · {$what} in {$this->location->code} · {$this->reason->name}";
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        app(AdjustmentPoster::class)->post($this);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        $this->update(['status' => RequestStatus::Rejected]);
    }
}
