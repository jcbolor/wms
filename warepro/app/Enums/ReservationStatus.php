<?php

namespace App\Enums;

enum ReservationStatus: string
{
    /** Held for a request, not yet tied to a bin. */
    case Reserved = 'reserved';

    /** Tied to a specific bin and lot for picking. */
    case Allocated = 'allocated';

    /** Picked: the claim has turned into a real stock movement. */
    case Consumed = 'consumed';

    /** Given up (request cancelled or short-picked). */
    case Released = 'released';

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Reserved, self::Allocated];
    }
}
