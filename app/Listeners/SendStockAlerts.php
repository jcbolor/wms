<?php

namespace App\Listeners;

use App\Events\StockPosted;
use App\Support\Stock\StockAlerts;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * After every stock movement: corrections, low stock and movement alerts (see StockAlerts).
 *
 * Queued, so working out who to tell never slows down the scan that moved the stock.
 *
 * Registered by Laravel's listener discovery from the handle method signature.
 */
class SendStockAlerts implements ShouldQueue
{
    public function __construct(
        private StockAlerts $alerts,
        private CurrentCustomer $currentCustomer,
    ) {}

    public function handle(StockPosted $event): void
    {
        $this->currentCustomer->runAs($event->transaction->customer_id, fn () => $this->alerts->posted($event->transaction));
    }
}
