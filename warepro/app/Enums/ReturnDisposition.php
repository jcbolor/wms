<?php

namespace App\Enums;

/**
 * What happens to returned stock, decided by the Warehouse Manager.
 */
enum ReturnDisposition: string
{
    /** Back to sellable stock (on the dock, ready for put-away). */
    case Restock = 'restock';

    /** Kept but marked damaged. */
    case Damaged = 'damaged';

    /** Removed from stock entirely. */
    case WriteOff = 'write_off';

    public function label(): string
    {
        return match ($this) {
            self::Restock => 'Restock',
            self::Damaged => 'Keep as damaged',
            self::WriteOff => 'Write off',
        };
    }
}
