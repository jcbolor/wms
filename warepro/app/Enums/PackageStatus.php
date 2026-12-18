<?php

namespace App\Enums;

enum PackageStatus: string
{
    case Sealed = 'sealed';
    case Verified = 'verified';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';

    public function label(): string
    {
        return match ($this) {
            self::Sealed => 'Packed, to verify',
            self::Verified => 'Verified',
            self::Dispatched => 'Dispatched',
            self::Delivered => 'Delivered',
        };
    }
}
