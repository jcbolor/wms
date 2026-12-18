<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A stock movement that cannot be posted as asked: not enough stock, unbalanced lines,
 * a missing lot. Shown to the user as a 422 with the message.
 */
class StockException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
