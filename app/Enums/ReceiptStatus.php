<?php

namespace App\Enums;

enum ReceiptStatus: string
{
    /** Created, waiting for the receiver's count. */
    case Draft = 'draft';

    /** Counted by the receiver, waiting for the independent check. */
    case Counted = 'counted';

    /** Counts differ, more arrived than allowed, or goods were rejected: waiting for approval. */
    case Discrepancy = 'discrepancy';

    /** Posted to stock. */
    case Completed = 'completed';

    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'To count',
            self::Counted => 'To check',
            self::Discrepancy => 'Discrepancy',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
