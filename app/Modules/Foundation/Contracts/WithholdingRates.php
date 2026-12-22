<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What Purchasing may ask of Tax: the withholding rate for an ATC such as WC158. */
interface WithholdingRates
{
    /** @return numeric-string|null percent, or null when the ATC is unknown or Tax is off */
    public function rateFor(Company $company, ?string $atc): ?string;
}
