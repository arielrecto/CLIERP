<?php

namespace App\Modules\Sales\Services;

/** Line and document amounts in exact decimals. Prices are VAT-exclusive; VAT is a separate figure. */
final class SalesMath
{
    /** @return numeric-string */
    public static function decimal(mixed $value, int $scale = 4): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        if (! is_numeric($s)) {
            throw new SalesException('Quantities and prices must be numbers.');
        }

        return bcadd($s, '0', $scale);
    }

    /**
     * @param  numeric-string  $quantity
     * @param  numeric-string  $unitPrice
     * @param  numeric-string  $taxRate  percent
     * @return array{amount: numeric-string, tax: numeric-string}
     */
    public static function line(string $quantity, string $unitPrice, string $taxRate): array
    {
        $amount = self::round(bcmul($quantity, $unitPrice, 8));

        return ['amount' => $amount, 'tax' => self::round(bcmul($amount, bcdiv($taxRate, '100', 8), 8))];
    }

    /**
     * @param  list<array{amount: numeric-string, tax: numeric-string}>  $rows
     * @return array{subtotal: numeric-string, tax_total: numeric-string, total: numeric-string}
     */
    public static function totals(array $rows): array
    {
        $subtotal = '0.00';
        $tax = '0.00';
        foreach ($rows as $r) {
            $subtotal = bcadd($subtotal, $r['amount'], 2);
            $tax = bcadd($tax, $r['tax'], 2);
        }

        return ['subtotal' => $subtotal, 'tax_total' => $tax, 'total' => bcadd($subtotal, $tax, 2)];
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
}
