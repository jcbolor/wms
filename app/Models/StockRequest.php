<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\StockRequestStatus;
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
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A store's request for stock: approved, allocated to bins, picked, packed, dispatched, delivered.
 */
#[Fillable(['warehouse_id', 'request_no', 'store_id', 'backorder_of_id', 'status', 'requested_by', 'needed_by', 'notes'])]
class StockRequest extends Model implements Approvable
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
            'status' => StockRequestStatus::class,
            'needed_by' => 'date',
            'allocated_at' => 'datetime',
            'picked_at' => 'datetime',
            'packed_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockRequestLine::class)->orderBy('id');
    }

    /**
     * The request this one carries the unshipped rest of.
     *
     * @return BelongsTo<StockRequest, $this>
     */
    public function backorderOf(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class, 'backorder_of_id');
    }

    /**
     * Requests created for what this one could not ship.
     *
     * @return HasMany<StockRequest, $this>
     */
    public function backorders(): HasMany
    {
        return $this->hasMany(StockRequest::class, 'backorder_of_id');
    }

    /**
     * What was done about stock the store did not receive.
     *
     * @return HasMany<DeliveryShortfall, $this>
     */
    public function shortfalls(): HasMany
    {
        return $this->hasMany(DeliveryShortfall::class)->orderBy('id');
    }

    /**
     * @return HasMany<Package, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(Package::class)->orderBy('id');
    }

    /**
     * @return HasOne<Dispatch, $this>
     */
    public function dispatch(): HasOne
    {
        return $this->hasOne(Dispatch::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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
        return ApprovalAction::StockRequest;
    }

    public function approvalQuantity(): string
    {
        return $this->lines->reduce(fn (string $sum, StockRequestLine $line) => bcadd($sum, Qty::of($line->quantity), 4), '0');
    }

    public function approvalValue(): ?string
    {
        $costs = app(CostService::class);
        $total = '0';
        foreach ($this->lines as $line) {
            $value = $costs->valueOf($line->sku_id, (string) $line->quantity);
            if ($value === null) {
                return null;
            }
            $total = bcadd($total, $value, 2);
        }

        return $total;
    }

    public function approvalSummary(): string
    {
        $this->loadMissing('store');

        return "{$this->request_no} · {$this->store->name} · {$this->lines->count()} lines, ".Qty::format($this->approvalQuantity()).' units';
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        app(OutboundService::class)->allocate($this);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        $this->update(['status' => StockRequestStatus::Rejected]);
    }
}
