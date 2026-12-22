<?php

namespace App\Modules\Tax\Services;

/**
 * Tax maths in exact decimals. Amounts are strings so nothing passes through a float.
 * Rates are percents (12 means 12%). Results are rounded half-up to centavos.
 */
final class TaxCalculator
{
    /**
     * VAT-exclusive base from a VAT-inclusive amount: inclusive ÷ (1 + rate/100).
     *
     * @param  numeric-string  $inclusive
     * @param  numeric-string  $ratePercent
     * @return numeric-string
     */
    public function exclusiveFromInclusive(string $inclusive, string $ratePercent): string
    {
        $divisor = bcadd('1', bcdiv($ratePercent, '100', 8), 8);

        return $this->round(bcdiv($inclusive, $divisor, 8));
    }

    /**
     * Tax on a VAT-exclusive amount.
     *
     * @param  numeric-string  $exclusive
     * @param  numeric-string  $ratePercent
     * @return numeric-string
     */
    public function taxOn(string $exclusive, string $ratePercent): string
    {
        return $this->round(bcmul($exclusive, bcdiv($ratePercent, '100', 8), 8));
    }

    /**
     * @param  numeric-string  $inclusive
     * @param  numeric-string  $ratePercent
     * @return array{exclusive: numeric-string, tax: numeric-string, inclusive: numeric-string}
     */
    public function fromInclusive(string $inclusive, string $ratePercent): array
    {
        $inclusive = $this->round($inclusive);
        $exclusive = $this->exclusiveFromInclusive($inclusive, $ratePercent);

        // Tax is the remainder, so exclusive + tax always equals what the customer paid.
        return ['exclusive' => $exclusive, 'tax' => bcsub($inclusive, $exclusive, 2), 'inclusive' => $inclusive];
    }

    /**
     * @param  numeric-string  $exclusive
     * @param  numeric-string  $ratePercent
     * @return array{exclusive: numeric-string, tax: numeric-string, inclusive: numeric-string}
     */
    public function fromExclusive(string $exclusive, string $ratePercent): array
    {
        $exclusive = $this->round($exclusive);
        $tax = $this->taxOn($exclusive, $ratePercent);

        return ['exclusive' => $exclusive, 'tax' => $tax, 'inclusive' => bcadd($exclusive, $tax, 2)];
    }

    /**
     * Expanded withholding tax is figured on the VAT-exclusive amount, never the gross.
     *
     * @param  numeric-string  $exclusive
     * @param  numeric-string  $ratePercent
     * @return numeric-string
     */
    public function withholding(string $exclusive, string $ratePercent): string
    {
        return $this->taxOn($exclusive, $ratePercent);
    }

    /**
     * Half-up to 2 places, correct for negatives too (credit notes).
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    public function round(string $value): string
    {
        $adjust = bccomp($value, '0', 8) >= 0 ? '0.005' : '-0.005';

        return bcadd($value, $adjust, 2);
    }
}
