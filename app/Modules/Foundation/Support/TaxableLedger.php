<?php

namespace App\Modules\Foundation\Support;

use App\Modules\Foundation\Contracts\TaxableTransactions;
use App\Modules\Foundation\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;

/** Every invoicing module tags its entries as 'tax.entries'; this reads them as one. With none installed there is nothing to list. */
final class TaxableLedger implements TaxableTransactions
{
    public const TAG = 'tax.entries';

    public function __construct(private Application $app) {}

    public function between(Company $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $all = [];
        foreach ($this->app->tagged(self::TAG) as $source) {
            if ($source instanceof TaxableTransactions) {
                array_push($all, ...$source->between($company, $from, $to));
            }
        }
        usort($all, fn (TaxableEntry $a, TaxableEntry $b) => [$a->date, $a->number] <=> [$b->date, $b->number]);

        return $all;
    }
}
