<?php

namespace App\Events;

use App\Models\StockTransaction;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A stock transaction was posted. Sent only once the database transaction commits,
 * so listeners never act on a posting that was rolled back.
 */
class StockPosted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public StockTransaction $transaction) {}
}
