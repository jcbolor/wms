<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use App\Support\Stock\Qty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['location_id', 'sku_id', 'lot_id', 'system_quantity', 'counted_quantity', 'recount_quantity'])]
class CycleCountLine extends Model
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
            'system_quantity' => 'decimal:4',
            'counted_quantity' => 'decimal:4',
            'recount_quantity' => 'decimal:4',
        ];
    }

    /**
     * The final count: the recount when there was one.
     *
     * @return numeric-string|null
     */
    public function finalQuantity(): ?string
    {
        $value = $this->recount_quantity ?? $this->counted_quantity;

        return $value === null ? null : Qty::of($value);
    }

    /**
     * Counted minus system; positive means more found than recorded.
     *
     * @return numeric-string
     */
    public function variance(): string
    {
        return bcsub($this->finalQuantity() ?? '0', Qty::of($this->system_quantity), 4);
    }

    /**
     * @return BelongsTo<CycleCount, $this>
     */
    public function cycleCount(): BelongsTo
    {
        return $this->belongsTo(CycleCount::class, 'cycle_count_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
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
}
