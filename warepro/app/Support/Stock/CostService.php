<?php

namespace App\Support\Stock;

use App\Models\StockLedgerEntry;

/**
 * Weighted average cost per base unit, from every costed receipt and opening balance.
 */
class CostService
{
    /**
     * @return numeric-string|null null when the SKU was never received with a cost
     */
    public function averageCost(int $skuId): ?string
    {
        $row = StockLedgerEntry::query()
            ->where('sku_id', $skuId)
            ->whereNotNull('unit_cost')
            ->where('quantity', '>', 0)
            ->selectRaw('SUM(quantity * unit_cost) as total_cost, SUM(quantity) as total_quantity')
            ->first();

        if (! $row || ! $row->total_quantity || (float) $row->total_quantity === 0.0) {
            return null;
        }

        return bcdiv((string) $row->total_cost, (string) $row->total_quantity, 4);
    }

    /**
     * Value of a quantity at average cost, or null when the cost is unknown.
     *
     * @return numeric-string|null
     */
    public function valueOf(int $skuId, string $quantity): ?string
    {
        $cost = $this->averageCost($skuId);

        return $cost === null ? null : bcmul(ltrim($quantity, '-'), $cost, 2);
    }
}
