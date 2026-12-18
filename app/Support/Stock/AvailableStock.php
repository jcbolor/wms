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
}
