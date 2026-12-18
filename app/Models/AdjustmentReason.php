<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\AdjustmentReasonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'is_active'])]
class AdjustmentReason extends Model
{
    /** @use HasFactory<AdjustmentReasonFactory> */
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
            'is_active' => 'boolean',
        ];
    }
}
