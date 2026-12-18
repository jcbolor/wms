<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class CustomerScope implements Scope
{
    /**
     * Limit every query to the current customer's rows.
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('customer_id'), app(CurrentCustomer::class)->id());
    }
}
