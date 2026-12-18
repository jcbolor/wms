<?php

namespace App\Support\Stock;

/**
 * Small helpers for quantities kept as decimal strings (4 places), so no float rounding creeps in.
 */
final class Qty
{
    /**
     * "12.5000" → "12.5", "100.0000" → "100", "100" → "100".
     */
    public static function format(string|int|float|null $quantity): string
    {
        $value = (string) ($quantity ?? '0');

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /**
     * @return numeric-string
     */
    public static function of(string|int|float|null $quantity): string
    {
        return bcadd((string) ($quantity ?? '0'), '0', 4);
    }

    /**
     * @return numeric-string
     */
    public static function negate(string|int|float $quantity): string
    {
        return bcmul((string) $quantity, '-1', 4);
    }
}
