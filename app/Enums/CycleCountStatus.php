<?php

namespace App\Enums;

enum CycleCountStatus: string
{
    case Open = 'open';
    case Recount = 'recount';
    case PendingApproval = 'pending_approval';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'To count',
            self::Recount => 'To recount',
            self::PendingApproval => 'Waiting for approval',
            self::Posted => 'Posted',
            self::Cancelled => 'Cancelled',
        };
    }
}
