<?php

namespace App\Modules\Purchasing\Services;

/** Line and document amounts in exact decimals. Prices are VAT-exclusive; VAT is a separate line figure. */
final class DocumentMath
{
    /**
     * @param  numeric-string  $quantity
     * @param  numeric-string  $unitPrice
     * @param  numeric-string  $taxRate  percent
     * @return array{amount: numeric-string, tax: numeric-string}
     */
    public static function line(string $quantity, string $unitPrice, string $taxRate): array
    {
        $amount = self::round(bcmul($quantity, $unitPrice, 8));
        $tax = self::round(bcmul($amount, bcdiv($taxRate, '100', 8), 8));

        return ['amount' => $amount, 'tax' => $tax];
    }

    /**
     * Half-up rounding to centavos.
     *
     * @param  numeric-string  $n
     * @return numeric-string
     */
    public static function round(string $n): string
    {
        $adjust = bccomp($n, '0', 8) >= 0 ? '0.005' : '-0.005';

        return bcadd(bcadd($n, $adjust, 8), '0', 2);
    }

    /**
     * A user-supplied number as an exact decimal string.
     *
     * @return numeric-string
     */
    public static function decimal(mixed $value, int $scale = 4): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        if (! is_numeric($s)) {
            throw new PurchasingException('Quantities and prices must be numbers.');
        }

        return bcadd($s, '0', $scale);
    }
}
