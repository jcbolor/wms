<?php

namespace App\Enums;

enum StockRequestStatus: string
{
    case PendingApproval = 'pending_approval';
    case Backordered = 'backordered';
    case Allocated = 'allocated';
    case Picking = 'picking';
    case Picked = 'picked';
    case Packed = 'packed';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Waiting for approval',
            self::Backordered => 'Waiting for stock',
            self::Allocated => 'To pick',
            self::Picking => 'Picking',
            self::Picked => 'To pack',
            self::Packed => 'Ready to dispatch',
            self::Dispatched => 'On the way',
            self::Delivered => 'Delivered',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }
}
