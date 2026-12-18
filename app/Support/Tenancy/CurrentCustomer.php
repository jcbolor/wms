<?php

namespace App\Support\Tenancy;

use App\Exceptions\MissingCustomerContext;

/**
 * Holds the customer that the current request or job is acting for.
 *
 * Registered as a scoped binding, so it is reset between requests and queued jobs.
 */
class CurrentCustomer
{
    private ?int $id = null;

    public function set(int $id): void
    {
        $this->id = $id;
    }

    public function clear(): void
    {
        $this->id = null;
    }

    public function has(): bool
    {
        return $this->id !== null;
    }

    public function id(): int
    {
        return $this->id ?? throw new MissingCustomerContext;
    }

    /**
     * Run a callback as the given customer, restoring the previous context afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(int $id, callable $callback): mixed
    {
        $previous = $this->id;
        $this->id = $id;

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
