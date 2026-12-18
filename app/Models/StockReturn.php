<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\ReturnStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Support\Returns\ReturnService;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Goods sent back by a store: received into quarantine, then restocked, kept as damaged
 * or written off once the Warehouse Manager approves the disposition.
 */
#[Fillable(['warehouse_id', 'return_no', 'store_id', 'stock_request_id', 'status', 'received_by', 'received_at', 'notes'])]
class StockReturn extends Model implements Approvable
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
            'status' => ReturnStatus::class,
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockReturnLine::class)->orderBy('id');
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
     * @return BelongsTo<StockRequest, $this>
     */
    public function stockRequest(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function approvalAction(): ApprovalAction
    {
        return ApprovalAction::ReturnDisposition;
    }

    public function approvalQuantity(): string
    {
        return $this->lines->reduce(fn (string $sum, StockReturnLine $line) => bcadd($sum, Qty::of($line->quantity), 4), '0');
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
        $this->loadMissing(['store', 'lines.sku']);
        $plan = $this->lines->map(fn ($line) => Qty::format($line->quantity).' × '.$line->sku->code.': '.strtolower($line->disposition?->label() ?? '?'))->implode(', ');

        return "{$this->return_no} · {$this->store->name} · {$plan}";
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        app(ReturnService::class)->complete($this);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        $this->update(['status' => ReturnStatus::AwaitingDisposition]);
    }
}
