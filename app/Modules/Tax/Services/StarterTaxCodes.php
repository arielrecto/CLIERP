<?php

namespace App\Modules\Tax\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Tax\Models\TaxCode;

/**
 * Only VAT, zero-rated and exempt are seeded. Percentage tax and withholding (ATC) rates change by
 * regulation, so they are entered by the company's accountant and confirmed against current BIR rules.
 */
class StarterTaxCodes
{
    /** code => [name, kind, rate, applies_to, ledger account code] */
    private const CODES = [
        'VAT12-OUT' => ['Output VAT 12%', 'vat', '12', 'sales', '21350'],
        'VAT12-IN' => ['Input VAT 12%', 'vat', '12', 'purchases', '12110'],
        'ZERO' => ['VAT zero-rated', 'zero_rated', '0', 'both', null],
        'EXEMPT' => ['VAT exempt', 'exempt', '0', 'both', null],
    ];

    public function seed(Company $company): void
    {
        foreach (self::CODES as $code => [$name, $kind, $rate, $appliesTo, $account]) {
            TaxCode::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'code' => $code], [
                'name' => $name, 'kind' => $kind, 'rate' => $rate, 'applies_to' => $appliesTo, 'account_code' => $account,
            ]);
        }
    }
}
