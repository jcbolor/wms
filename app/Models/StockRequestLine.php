<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['sku_id', 'quantity', 'allocated_quantity', 'picked_quantity', 'packed_quantity'])]
class StockRequestLine extends Model
{
    use BelongsToCustomer;

    protected $attributes = [
        'allocated_quantity' => 0,
        'picked_quantity' => 0,
        'packed_quantity' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'allocated_quantity' => 'decimal:4',
            'picked_quantity' => 'decimal:4',
            'packed_quantity' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<StockRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class, 'stock_request_id');
    }

    /**
     * @return BelongsTo<Sku, $this>
     */
    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    /**
     * The bin allocations (pick tasks) for this line.
     *
     * @return MorphMany<StockReservation, $this>
     */
    public function reservations(): MorphMany
    {
        return $this->morphMany(StockReservation::class, 'reservable');
    }
}
