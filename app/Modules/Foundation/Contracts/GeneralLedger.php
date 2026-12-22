<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;
use Carbon\CarbonImmutable;

/** What other modules may ask of Accounting: post a balanced journal. Absent or off, callers simply skip posting. */
interface GeneralLedger
{
    public function enabledFor(Company $company): bool;

    /**
     * @param  list<array{account: string, debit?: string|null, credit?: string|null, memo?: string|null}>  $lines
     * @return string the journal number
     */
    public function post(Company $company, CarbonImmutable $date, string $memo, array $lines, string $source, string $key, ?int $userId): string;
}
