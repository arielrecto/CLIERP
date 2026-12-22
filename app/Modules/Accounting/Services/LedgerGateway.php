<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use Carbon\CarbonImmutable;

class LedgerGateway implements GeneralLedger
{
    public function __construct(private JournalPoster $poster, private CompanyModules $modules) {}

    public function enabledFor(Company $company): bool
    {
        return $this->modules->isEnabled($company, 'accounting');
    }

    public function post(Company $company, CarbonImmutable $date, string $memo, array $lines, string $source, string $key, ?int $userId): string
    {
        return $this->poster->post($company, new JournalDraft($date, $memo, $lines, $source, $key), $userId ? User::find($userId) : null)->number;
    }
}
