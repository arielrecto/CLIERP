<?php

namespace App\Modules\Products\Services;

use InvalidArgumentException;

/** Exact decimal unit maths (no floats), so 12 boxes of 24 is always 288. */
final class UnitConverter
{
    /**
     * @param  numeric-string  $quantity
     * @param  numeric-string  $factor  base units per one other unit
     * @return numeric-string
     */
    public static function toBase(string $quantity, string $factor): string
    {
        if (bccomp($factor, '0', 4) <= 0) {
            throw new InvalidArgumentException('A unit factor must be greater than zero.');
        }

        return self::trim(bcmul($quantity, $factor, 4));
    }

    /**
     * @param  numeric-string  $baseQuantity
     * @param  numeric-string  $factor
     * @return numeric-string
     */
    public static function fromBase(string $baseQuantity, string $factor): string
    {
        if (bccomp($factor, '0', 4) <= 0) {
            throw new InvalidArgumentException('A unit factor must be greater than zero.');
        }

        return self::trim(bcdiv($baseQuantity, $factor, 4));
    }

    /**
     * @param  numeric-string  $n
     * @return numeric-string
     */
    private static function trim(string $n): string
    {
        $trimmed = str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;

        return is_numeric($trimmed) ? $trimmed : $n;
    }
}
