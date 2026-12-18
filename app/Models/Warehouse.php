<?php

namespace App\Models;

use App\Enums\LocationKind;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'address', 'is_active'])]
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use Auditable, BelongsToCustomer, HasFactory;

    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        // Every warehouse gets its virtual locations, a receiving dock and a packing area.
        static::created(function (Warehouse $warehouse): void {
            foreach ([LocationKind::Dock, LocationKind::Staging, ...LocationKind::virtual()] as $kind) {
                $warehouse->locations()->create([
                    'code' => strtoupper($kind->value),
                    'kind' => $kind,
                ]);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /**
     * The warehouse's location of a given kind (its dock, staging area or a virtual location).
     */
    public function locationOfKind(LocationKind $kind): Location
    {
        return $this->locations()->where('kind', $kind)->orderBy('id')->firstOrFail();
    }
}
