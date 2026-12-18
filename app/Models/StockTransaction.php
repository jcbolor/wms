<?php

namespace App\Models;

use App\Enums\StockTransactionType;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One confirmed stock event. Written only by App\Support\Stock\StockPoster; never changed.
 */
#[Fillable(['warehouse_id', 'type', 'reference_type', 'reference_id', 'reverses_id', 'idempotency_key', 'posted_by', 'posted_at', 'note'])]
class StockTransaction extends Model
{
    use BelongsToCustomer;

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock transactions cannot be changed. Post a reversal instead.'));
        static::deleting(fn () => throw new LogicException('Stock transactions cannot be deleted. Post a reversal instead.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockTransactionType::class,
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StockLedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(StockLedgerEntry::class);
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
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The reversal that undid this transaction, if any.
     *
     * @return HasOne<StockTransaction, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(StockTransaction::class, 'reverses_id');
    }
}
