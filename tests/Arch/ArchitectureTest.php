<?php

use App\Models\Concerns\BelongsToCustomer;
use App\Models\Customer;
use App\Models\User;

// Every model holding a customer's data must be scoped to that customer.
// Customer and User are the only exceptions: they are looked up before a customer is known.
arch('customer-owned models use the customer scope')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(BelongsToCustomer::class)
    ->ignoring([Customer::class, User::class, 'App\Models\Concerns', 'App\Models\Scopes']);

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump'])
    ->not->toBeUsed();
