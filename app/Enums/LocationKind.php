<?php

namespace App\Enums;

/**
 * What a location is. Virtual locations stand for "outside the warehouse", so every
 * stock transaction can balance to zero; physical ones hold real stock and never go negative.
 */
enum LocationKind: string
{
    case Bin = 'bin';
    case Dock = 'dock';
    case Staging = 'staging';
    case Supplier = 'supplier';
    case Dispatched = 'dispatched';
    case Adjustment = 'adjustment';

    public function isVirtual(): bool
    {
        return in_array($this, [self::Supplier, self::Dispatched, self::Adjustment], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Bin => 'Bin',
            self::Dock => 'Receiving dock',
            self::Staging => 'Packing staging',
            self::Supplier => 'Supplier (virtual)',
            self::Dispatched => 'Dispatched (virtual)',
            self::Adjustment => 'Adjustments (virtual)',
        };
    }

    /**
     * @return list<self>
     */
    public static function virtual(): array
    {
        return array_values(array_filter(self::cases(), fn (self $kind) => $kind->isVirtual()));
    }
}
