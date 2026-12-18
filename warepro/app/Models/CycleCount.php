<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\CycleCountStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Support\Inventory\CycleCountService;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A blind count of a set of bins. Differences are recounted, then approved, then posted.
 */
#[Fillable(['warehouse_id', 'count_no', 'status', 'created_by', 'note'])]
class CycleCount extends Model implements Approvable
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
            'status' => CycleCountStatus::class,
            'counted_at' => 'datetime',
            'recounted_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<CycleCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CycleCountLine::class)->orderBy('location_id')->orderBy('sku_id');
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
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recounter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recounted_by');
    }

    public function approvalAction(): ApprovalAction
    {
        return ApprovalAction::CycleCountVariance;
    }

    public function approvalQuantity(): string
    {
        return $this->lines->reduce(fn (string $sum, CycleCountLine $line) => bcadd($sum, ltrim($line->variance(), '-'), 4), '0');
    }

    public function approvalValue(): ?string
    {
        $costs = app(CostService::class);
        $total = '0';

        foreach ($this->lines as $line) {
            if (bccomp($line->variance(), '0', 4) === 0) {
                continue;
            }
            $value = $costs->valueOf($line->sku_id, $line->variance());
            if ($value === null) {
                return null;
            }
            $total = bcadd($total, $value, 2);
        }

        return $total;
    }

    public function approvalSummary(): string
    {
        $differing = $this->lines->filter(fn (CycleCountLine $line) => bccomp($line->variance(), '0', 4) !== 0)->count();

        return "{$this->count_no} · {$differing} of {$this->lines->count()} lines differ, ".Qty::format($this->approvalQuantity()).' units in total';
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        app(CycleCountService::class)->post($this);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        app(CycleCountService::class)->reopenForRecount($this);
    }
}
