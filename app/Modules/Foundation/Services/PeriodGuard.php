<?php

namespace App\Modules\Foundation\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\FiscalPeriod;
use Carbon\CarbonInterface;

/**
 * Other modules call this before posting anything dated into a period.
 * Open: anyone may post. Closed: only users holding foundation.periods.post_closed.
 * Locked: nobody; correct with a reversing entry dated in an open period.
 */
class PeriodGuard
{
    public function __construct(private PermissionChecker $permissions) {}

    public function assertPostable(Company $company, CarbonInterface $date, ?User $user): void
    {
        $period = FiscalPeriod::where('company_id', $company->id)
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first();

        if (! $period) {
            throw new PeriodLockedException('No fiscal period exists for '.$date->toDateString().'. Generate the year first.');
        }

        match ($period->status) {
            FiscalPeriod::OPEN => null,
            FiscalPeriod::CLOSED => $user && $this->permissions->allows($user, 'foundation.periods.post_closed', $company)
                ? null
                : throw new PeriodLockedException("Period {$period->year}-{$period->number} is closed. Only the chief accountant may post."),
            default => throw new PeriodLockedException("Period {$period->year}-{$period->number} is locked. Post a reversing entry in an open period."),
        };
    }
}
