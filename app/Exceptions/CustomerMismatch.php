<?php

namespace App\Exceptions;

use LogicException;

class CustomerMismatch extends LogicException
{
    public function __construct(int $expected, int $given)
    {
        parent::__construct("Record belongs to customer {$given}, but the current customer is {$expected}.");
    }
}
