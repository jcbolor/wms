<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\RequestStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to move stock between two bins: approved first, then carried out by scanning both bins.
 */
#[Fillable(['warehouse_id', 'transfer_no', 'from_location_id', 'to_location_id', 'sku_id', 'lot_id', 'quantity', 'status', 'requested_by', 'note'])]
class TransferRequest extends Model implements Approvable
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
            'quantity' => 'decimal:4',
            'performed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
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
        return ApprovalAction::BinTransfer;
    }

    public function approvalQuantity(): string
    {
        return Qty::of($this->quantity);
    }

    public function approvalValue(): ?string
    {
        return app(CostService::class)->valueOf($this->sku_id, (string) $this->quantity);
    }

    public function approvalSummary(): string
    {
        $this->loadMissing(['sku', 'fromLocation', 'toLocation']);

        return sprintf('%s · %s × %s, %s → %s', $this->transfer_no, Qty::format($this->quantity), $this->sku->code, $this->fromLocation->code, $this->toLocation->code);
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        $this->update(['status' => RequestStatus::Approved]);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        $this->update(['status' => RequestStatus::Rejected]);
    }
}
