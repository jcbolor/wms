<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\RequestStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Support\Outbound\OutboundService;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Settles what a store reported missing from a delivery. It is a stock write-off, so it goes
 * through the inventory adjustment approval rule; once approved the missing units are posted
 * as lost and, when `resend` is set, sent again on a new request.
 */
#[Fillable(['stock_request_id', 'resend', 'note', 'status', 'requested_by', 'resend_request_id', 'posted_at'])]
class DeliveryShortfall extends Model implements Approvable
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
            'resend' => 'boolean',
            'status' => RequestStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StockRequest, $this>
     */
    public function stockRequest(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class);
    }

    /**
     * @return BelongsTo<StockRequest, $this>
     */
    public function resendRequest(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class, 'resend_request_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * The short package lines this settles.
     *
     * @return HasMany<PackageItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PackageItem::class);
    }

    /**
     * Missing quantity of one package line.
     */
    public static function missingOf(PackageItem $item): string
    {
        return bcsub(Qty::of($item->quantity), Qty::of($item->received_quantity ?? $item->quantity), 4);
    }

    public function approvalAction(): ApprovalAction
    {
        return ApprovalAction::InventoryAdjustment;
    }

    public function approvalQuantity(): string
    {
        return $this->items->reduce(fn (string $sum, PackageItem $item) => bcadd($sum, self::missingOf($item), 4), '0');
    }

    public function approvalValue(): ?string
    {
        $costs = app(CostService::class)->averageCosts($this->items->pluck('sku_id')->unique()->values()->all());
        $total = '0';

        foreach ($this->items as $item) {
            $value = app(CostService::class)->valueAt($costs[$item->sku_id] ?? null, self::missingOf($item));
            if ($value === null) {
                return null;
            }
            $total = bcadd($total, $value, 2);
        }

        return $total;
    }

    public function approvalSummary(): string
    {
        $this->loadMissing(['stockRequest.store', 'items.sku']);

        $what = $this->items->map(fn (PackageItem $item) => Qty::format(self::missingOf($item)).' × '.$item->sku->code)->join(', ');

        return sprintf(
            '%s to %s · not received: %s · write off%s',
            $this->stockRequest->request_no,
            $this->stockRequest->store->name,
            $what,
            $this->resend ? ' and send again' : '',
        );
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        app(OutboundService::class)->settleShortfall($this);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        $this->items()->update(['delivery_shortfall_id' => null]);
        $this->update(['status' => RequestStatus::Rejected]);
    }
}
