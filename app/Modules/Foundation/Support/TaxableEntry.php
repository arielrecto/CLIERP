<?php

namespace App\Modules\Foundation\Support;

use Carbon\CarbonImmutable;

/**
 * One taxable document line for the VAT lists and withholding certificates. Credit notes and returns carry negative amounts.
 * The base is VAT-exclusive; the withholding was taken from the vendor at the invoice.
 */
final readonly class TaxableEntry
{
    public const SALES = 'sales';

    public const PURCHASES = 'purchases';

    /**
     * @param  numeric-string  $base
     * @param  numeric-string  $vat
     * @param  numeric-string  $withheld
     */
    public function __construct(
        public string $side,
        public CarbonImmutable $date,
        public string $document,
        public string $number,
        public string $party,
        public ?string $tin,
        public string $base,
        public string $vat,
        public ?string $atc = null,
        public string $withheld = '0.00',
    ) {}
}
