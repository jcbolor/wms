<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\ReceiptStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Support\Receiving\ReceivingService;
use App\Support\Stock\Qty;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['warehouse_id', 'receipt_no', 'reference', 'supplier_id', 'supplier_name', 'status', 'notes'])]
class Receipt extends Model implements Approvable
{
    /** @use HasFactory<ReceiptFactory> */
    use Auditable, BelongsToCustomer, HasApprovalRequest, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReceiptStatus::class,
            'received_at' => 'datetime',
            'checked_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function approvalAction(): ApprovalAction
    {
        return ApprovalAction::ReceivingDiscrepancy;
    }

    /**
     * The size of the discrepancy: units that differ between counts, beyond expected, or rejected.
     */
    public function approvalQuantity(): string
    {
        return $this->lines->reduce(function (string $sum, ReceiptLine $line): string {
            $countGap = $line->checked_quantity !== null ? Qty::of(abs((float) bcsub(Qty::of($line->checked_quantity), Qty::of($line->received_quantity), 4))) : '0';
            $overExpected = $line->expected_quantity !== null ? Qty::of(max(0, (float) bcsub($line->finalQuantity(), Qty::of($line->expected_quantity), 4))) : '0';

            return bcadd($sum, bcadd(bcadd($countGap, $overExpected, 4), Qty::of($line->rejected_quantity), 4), 4);
        }, '0');
    }

    public function approvalValue(): ?string
    {
        return null;
    }

    public function approvalSummary(): string
    {
        return "{$this->receipt_no} · {$this->lines->count()} lines".($this->reference ? " · ref {$this->reference}" : '');
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        app(ReceivingService::class)->complete($this);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        app(ReceivingService::class)->reopenForRecount($this);
    }
}
