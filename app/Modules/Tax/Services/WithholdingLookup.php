<?php

namespace App\Modules\Tax\Services;

use App\Modules\Foundation\Contracts\WithholdingRates;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Tax\Models\TaxCode;

class WithholdingLookup implements WithholdingRates
{
    public function __construct(private CompanyModules $modules) {}

    public function rateFor(Company $company, ?string $atc): ?string
    {
        if (! $atc || ! $this->modules->isEnabled($company, 'tax')) {
            return null;
        }
        $rate = TaxCode::withoutGlobalScopes()->where(['company_id' => $company->id, 'kind' => 'ewt', 'atc' => $atc, 'is_active' => true])->value('rate');

        return is_string($rate) && is_numeric($rate) ? $rate : null;
    }
}
