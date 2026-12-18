<?php

namespace App\Enums;

/**
 * The physical condition of stock. Reservations are not statuses: they live in stock_reservations.
 */
enum StockStatus: string
{
    case Available = 'available';
    case Quarantine = 'quarantine';
    case Damaged = 'damaged';
    case Hold = 'hold';
    case InTransit = 'in_transit';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Quarantine => 'Quarantine',
            self::Damaged => 'Damaged',
            self::Hold => 'On hold',
            self::InTransit => 'In transit',
        };
    }
}
