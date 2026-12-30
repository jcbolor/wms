<?php

namespace App\Listeners;

use App\Enums\LocationKind;
use App\Enums\StockStatus;
use App\Events\StockPosted;
use App\Support\Outbound\OutboundService;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * When available stock lands in a bin, requests waiting for that SKU get another try at allocation.
 *
 * Queued, so the person who scanned the stock in does not wait while every waiting request is
 * allocated. Running it twice is harmless: a request that is no longer waiting is left alone.
 *
 * Registered by Laravel's listener discovery from the handle method signature.
 */
class FillBackorders implements ShouldQueue
{
    /**
     * Tried again when two movements of the same stock collide.
     */
    public int $tries = 3;

    /**
     * @var list<int> seconds to wait before each new try
     */
    public array $backoff = [5, 30];

    public function __construct(
        private OutboundService $outbound,
        private CurrentCustomer $currentCustomer,
    ) {}

    public function handle(StockPosted $event): void
    {
        $transaction = $event->transaction;

        $this->currentCustomer->runAs($transaction->customer_id, function () use ($transaction): void {
            $skuIds = $transaction->entries()
                ->where('quantity', '>', 0)
                ->where('stock_status', StockStatus::Available)
                ->whereHas('location', fn ($query) => $query->where('kind', LocationKind::Bin))
                ->distinct()
                ->pluck('sku_id')
                ->all();

            if ($skuIds !== []) {
                $this->outbound->fillBackorders($transaction->warehouse_id, $skuIds);
            }
        });
    }
}
