<?php

namespace App\Models\Concerns;

use App\Exceptions\CustomerMismatch;
use App\Models\Customer;
use App\Models\Scopes\CustomerScope;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Use on every model that holds a customer's business data.
 *
 * Reads are limited to the current customer, new rows are stamped with it,
 * and a row can never be saved under a different customer.
 */
trait BelongsToCustomer
{
    public static function bootBelongsToCustomer(): void
    {
        static::addGlobalScope(new CustomerScope);

        static::saving(function (Model $model): void {
            $current = app(CurrentCustomer::class)->id();

            if ($model->customer_id === null) {
                $model->customer_id = $current;
            } elseif ((int) $model->customer_id !== $current) {
                throw new CustomerMismatch($current, (int) $model->customer_id);
            }
        });
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
