<?php

namespace App\Modules\Logistics\Services;

/** Turns a stored quantity into an exact decimal string. */
final class DeliveryMath
{
    /** @return numeric-string */
    public static function decimal(mixed $value, int $scale = 4): string
    {
        $s = is_scalar($value) ? (string) $value : '0';

        return is_numeric($s) ? bcadd($s, '0', $scale) : bcadd('0', '0', $scale);
    }
}
