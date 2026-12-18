<?php

namespace App\Support\Stock;

use App\Enums\StockStatus;
use App\Models\Location;

/**
 * One line to post: a signed quantity in the SKU's base unit at one location.
 */
final readonly class LedgerLine
{
    /**
     * @param  numeric-string  $quantity  Positive adds stock to the location, negative takes it away.
     * @param  numeric-string|null  $unitCost
     * @param  numeric-string|null  $enteredQuantity
     */
    public function __construct(
        public Location $location,
        public int $skuId,
        public string $quantity,
        public StockStatus $status = StockStatus::Available,
        public ?int $lotId = null,
        public ?string $unitCost = null,
        public ?int $enteredUomId = null,
        public ?string $enteredQuantity = null,
    ) {}

    /**
     * The same line with its quantity negated, for the other side of a move.
     */
    public function opposite(Location $location, ?StockStatus $status = null): self
    {
        return new self($location, $this->skuId, Qty::negate($this->quantity), $status ?? $this->status, $this->lotId);
    }

    /**
     * Key of the balance row this line changes.
     */
    public function balanceKey(): string
    {
        return implode(':', [$this->location->id, $this->skuId, $this->lotId ?? 0, $this->status->value]);
    }
}
