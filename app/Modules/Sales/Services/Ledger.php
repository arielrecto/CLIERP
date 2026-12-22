<?php

namespace App\Modules\Sales\Services;

use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Models\Company;
use Carbon\CarbonImmutable;

/** Posts a sales journal when Accounting is on; otherwise the document stands on its own and nothing is posted. */
class Ledger
{
    public const RECEIVABLE = '11250';

    public const SALES = '40310';

    public const RETURNS = '40330';

    public const OUTPUT_VAT = '21350';

    public function __construct(private GeneralLedger $ledger) {}

    /**
     * @param  list<array{account: string, debit?: string|null, credit?: string|null, memo?: string|null}>  $lines
     * @return string|null the journal number, or null when nothing was posted
     */
    public function post(Company $company, CarbonImmutable $date, string $memo, array $lines, string $source, string $key, ?int $userId): ?string
    {
        if (! $this->ledger->enabledFor($company)) {
            return null;
        }

        return $this->ledger->post($company, $date, $memo, array_values(array_filter($lines, fn (array $l) => bccomp(SalesMath::decimal($l['debit'] ?? $l['credit'] ?? 0), '0', 2) > 0)), $source, $key, $userId);
    }
}
