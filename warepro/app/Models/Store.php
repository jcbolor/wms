<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A destination the customer supplies: one of its own stores or a mall concession.
 */
#[Fillable(['code', 'name', 'address', 'contact_name', 'contact_phone', 'is_active'])]
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use Auditable, BelongsToCustomer, HasFactory;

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
            'is_active' => 'boolean',
        ];
    }
}
