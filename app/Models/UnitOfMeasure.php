<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\UnitOfMeasureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name'])]
class UnitOfMeasure extends Model
{
    /** @use HasFactory<UnitOfMeasureFactory> */
    use BelongsToCustomer, HasFactory;

    protected $table = 'units_of_measure';
}
