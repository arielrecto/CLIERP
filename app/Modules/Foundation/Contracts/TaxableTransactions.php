<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Support\TaxableEntry;
use Carbon\CarbonImmutable;

/** What Tax reads from the modules that invoice: Sales and Purchasing each supply their own. */
interface TaxableTransactions
{
    /** @return list<TaxableEntry> */
    public function between(Company $company, CarbonImmutable $from, CarbonImmutable $to): array;
}
