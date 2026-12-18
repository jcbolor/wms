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
     * Average receipt cost of many SKUs in one query, keyed by SKU id. SKUs never received
     * with a cost are left out.
     *
     * @param  list<int>|null  $skuIds  null for every SKU
     * @return array<int, numeric-string>
     */
    public function averageCosts(?array $skuIds = null): array
    {
        if ($skuIds === []) {
            return [];
        }

        return StockLedgerEntry::query()
            ->when($skuIds !== null, fn ($query) => $query->whereIn('sku_id', $skuIds))
            ->whereNotNull('unit_cost')
            ->where('quantity', '>', 0)
            ->groupBy('sku_id')
            ->selectRaw('sku_id, SUM(quantity * unit_cost) as total_cost, SUM(quantity) as total_quantity')
            ->get()
            ->filter(fn ($row) => (float) $row->total_quantity !== 0.0)
            ->mapWithKeys(fn ($row) => [$row->sku_id => bcdiv((string) $row->total_cost, (string) $row->total_quantity, 4)])
            ->all();
    }

    /**
     * A quantity's value at a known average cost, or null when the cost is unknown.
     *
     * @param  numeric-string|null  $cost
     * @return numeric-string|null
     */
    public function valueAt(?string $cost, string $quantity): ?string
    {
        return $cost === null ? null : bcmul(ltrim($quantity, '-'), $cost, 2);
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
