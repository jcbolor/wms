<?php

namespace App\Models;

use App\Enums\StockStatus;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cached on-hand quantity per location, SKU, lot and status. Always equals the sum of the
 * ledger; `warepro:verify-ledger` checks it and `warepro:rebuild-balances` restores it.
 */
#[Fillable(['warehouse_id', 'location_id', 'sku_id', 'lot_id', 'stock_status', 'quantity', 'is_virtual', 'version', 'stocked_at'])]
class StockBalance extends Model
{
    use BelongsToCustomer;

    public const CREATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stock_status' => StockStatus::class,
            'quantity' => 'decimal:4',
            'is_virtual' => 'boolean',
            'version' => 'integer',
            'stocked_at' => 'datetime',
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
