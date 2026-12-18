<?php

namespace App\Models;

use App\Enums\LocationKind;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['code', 'zone', 'kind', 'is_active'])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use BelongsToCustomer, HasFactory;

    protected $attributes = [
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
            'kind' => LocationKind::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function isVirtual(): bool
    {
        return $this->kind->isVirtual();
    }
}
