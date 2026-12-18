<?php

namespace App\Enums;

/**
 * Lifecycle of a transfer or adjustment request.
 */
enum RequestStatus: string
{
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Waiting for approval',
            self::Approved => 'Approved, to do',
            self::Completed => 'Done',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }
}
