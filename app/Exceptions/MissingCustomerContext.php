<?php

namespace App\Exceptions;

use LogicException;

/**
 * Thrown when customer-owned data is touched with no customer context set.
 *
 * Failing loudly is deliberate: a silent unscoped query could expose one customer's stock to another.
 */
class MissingCustomerContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('No customer context is set. Customer-owned data cannot be read or written without one.');
    }
}
