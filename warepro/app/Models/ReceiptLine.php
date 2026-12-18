<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sku_id', 'uom_id', 'factor', 'expected_quantity', 'received_quantity', 'checked_quantity', 'rejected_quantity', 'reject_reason', 'lot_no', 'expiry_date', 'unit_cost'])]
class ReceiptLine extends Model
{
    use BelongsToCustomer;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'factor' => 'decimal:4',
            'expected_quantity' => 'decimal:4',
            'received_quantity' => 'decimal:4',
            'checked_quantity' => 'decimal:4',
            'rejected_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'expiry_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /**
     * @return BelongsTo<Sku, $this>
     */
    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    /**
     * @return BelongsTo<UnitOfMeasure, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'uom_id');
    }

    /**
     * The final count: the independent check when there was one, otherwise the receiver's.
     *
     * @return numeric-string
     */
    public function finalQuantity(): string
    {
        return Qty::of($this->checked_quantity ?? $this->received_quantity);
    }

    /**
     * @return numeric-string
     */
    public function acceptedQuantity(): string
    {
        return bcsub($this->finalQuantity(), Qty::of($this->rejected_quantity), 4);
    }

    /**
     * A quantity in this line's unit, converted to the SKU's base unit.
     *
     * @return numeric-string
     */
    public function toBase(string $quantity): string
    {
        return bcmul($quantity, (string) $this->factor, 4);
    }
}
