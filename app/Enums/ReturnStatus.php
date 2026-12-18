<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case AwaitingDisposition = 'awaiting_disposition';
    case PendingApproval = 'pending_approval';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingDisposition => 'In quarantine, to decide',
            self::PendingApproval => 'Waiting for approval',
            self::Completed => 'Completed',
        };
    }
}
