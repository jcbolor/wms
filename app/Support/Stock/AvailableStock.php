<?php

namespace App\Support\Stock;

use App\Enums\ReservationStatus;
use App\Enums\StockStatus;
use App\Models\StockBalance;
use App\Models\StockReservation;

/**
 * What can still be promised: available on-hand stock at real locations, minus open reservations.
 */
class AvailableStock
{
    /**
     * @return numeric-string
     */
    public function forSku(int $warehouseId, int $skuId, ?int $lotId = null): string
    {
        $onHand = (string) StockBalance::query()
            ->where('warehouse_id', $warehouseId)
            ->where('sku_id', $skuId)
            ->where('stock_status', StockStatus::Available)
            ->where('is_virtual', false)
            ->when($lotId, fn ($query) => $query->where('lot_id', $lotId))
            ->sum('quantity');

        $reserved = (string) StockReservation::query()
            ->where('warehouse_id', $warehouseId)
            ->where('sku_id', $skuId)
            ->whereIn('status', ReservationStatus::open())
            ->when($lotId, fn ($query) => $query->where('lot_id', $lotId))
            ->sum('quantity');

        return bcsub($onHand, $reserved, 4);
    }

    /**
     * What a bin can still give up: its available stock minus what is allocated there for picking.
     *
     * Pass `$current` inside a transaction that is about to promise stock: the reads then lock,
     * so they see what other transactions committed while this one waited, not an older snapshot.
     *
     * @return numeric-string
     */
    public function atLocation(int $locationId, int $skuId, ?int $lotId = null, bool $current = false): string
    {
        $onHand = (string) StockBalance::query()
            ->where('location_id', $locationId)
            ->where('sku_id', $skuId)
            ->where('lot_id', $lotId ?? 0)
            ->where('stock_status', StockStatus::Available)
            ->when($current, fn ($query) => $query->sharedLock())
            ->value('quantity');

        $allocated = (string) StockReservation::query()
            ->where('location_id', $locationId)
            ->where('sku_id', $skuId)
            ->where('lot_id', $lotId)
            ->where('status', ReservationStatus::Allocated)
            ->when($current, fn ($query) => $query->sharedLock())
            ->sum('quantity');

        return bcsub($onHand ?: '0', $allocated ?: '0', 4);
    }
}
