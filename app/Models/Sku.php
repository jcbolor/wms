<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\SkuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'color', 'size', 'base_uom_id', 'track_lot', 'track_expiry', 'min_quantity', 'is_active'])]
class Sku extends Model
{
    /** @use HasFactory<SkuFactory> */
    use Auditable, BelongsToCustomer, HasFactory;

    protected $attributes = [
        'track_lot' => false,
        'track_expiry' => false,
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'track_lot' => 'boolean',
            'track_expiry' => 'boolean',
            'min_quantity' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<UnitOfMeasure, $this>
     */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'base_uom_id');
    }

    /**
     * Pack levels (piece, inner, carton), each with its factor to the base unit and barcode.
     *
     * @return HasMany<SkuUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(SkuUnit::class)->orderBy('factor');
    }

    /**
     * @return HasMany<Lot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class);
    }

    /**
     * "Product name · colour · size", for lists and pick sheets.
     */
    public function description(): string
    {
        return collect([$this->product?->name, $this->color, $this->size])->filter()->implode(' · ');
    }
}
