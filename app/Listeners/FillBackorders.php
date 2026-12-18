<?php

namespace App\Listeners;

use App\Enums\LocationKind;
use App\Enums\StockStatus;
use App\Events\StockPosted;
use App\Support\Outbound\OutboundService;
use App\Support\Tenancy\CurrentCustomer;

/**
 * When available stock lands in a bin, requests waiting for that SKU get another try at allocation.
 *
 * Registered by Laravel's listener discovery from the handle method signature.
 */
class FillBackorders
{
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
