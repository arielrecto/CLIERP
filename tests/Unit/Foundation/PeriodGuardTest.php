<?php

namespace Tests\Unit\Foundation;

use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Services\FiscalPeriodService;
use App\Modules\Foundation\Services\PeriodGuard;
use App\Modules\Foundation\Services\PeriodLockedException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class PeriodGuardTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function periodFor($company, int $year, int $month): FiscalPeriod
    {
        app(FiscalPeriodService::class)->generateYear($company, $year);

        return FiscalPeriod::where(['company_id' => $company->id, 'year' => $year, 'number' => $month])->firstOrFail();
    }

    public function test_open_period_accepts_postings(): void
    {
        $company = $this->makeCompany();
        $this->periodFor($company, 2026, 3);
        app(PeriodGuard::class)->assertPostable($company, CarbonImmutable::create(2026, 3, 15), $this->userWithRole($company, 'Purchasing'));
        $this->assertTrue(true);
    }

    public function test_closed_period_only_accepts_the_chief_accountant(): void
    {
        $company = $this->makeCompany();
        app(FiscalPeriodService::class)->transition($this->periodFor($company, 2026, 3), 'closed');
        $date = CarbonImmutable::create(2026, 3, 15);
        $guard = app(PeriodGuard::class);

        $guard->assertPostable($company, $date, $this->userWithPermissions($company, ['foundation.periods.post_closed']));

        $this->expectException(PeriodLockedException::class);
        $guard->assertPostable($company, $date, $this->userWithRole($company, 'Purchasing'));
    }

    public function test_locked_period_rejects_everyone_even_admins(): void
    {
        $company = $this->makeCompany();
        $service = app(FiscalPeriodService::class);
        $p = $this->periodFor($company, 2026, 3);
        $service->transition($p, 'closed');
        $service->transition($p, 'locked');

        $this->expectException(PeriodLockedException::class);
        app(PeriodGuard::class)->assertPostable($company, CarbonImmutable::create(2026, 3, 31), $this->userWithRole($company, 'Admin'));
    }

    public function test_dates_without_a_period_are_rejected(): void
    {
        $this->expectException(PeriodLockedException::class);
        app(PeriodGuard::class)->assertPostable($this->makeCompany(), CarbonImmutable::create(1999, 1, 1), null);
    }

    public function test_last_day_of_the_month_belongs_to_that_period(): void
    {
        $company = $this->makeCompany();
        app(FiscalPeriodService::class)->transition($this->periodFor($company, 2026, 2), 'closed');

        $this->expectException(PeriodLockedException::class);
        app(PeriodGuard::class)->assertPostable($company, CarbonImmutable::create(2026, 2, 28), null);
    }

    public function test_locked_is_final_and_open_cannot_jump_to_locked(): void
    {
        $company = $this->makeCompany();
        $service = app(FiscalPeriodService::class);
        $p = $this->periodFor($company, 2026, 4);

        try {
            $service->transition($p, 'locked');
            $this->fail('open → locked must be refused');
        } catch (ValidationException) {
        }
        $service->transition($p, 'closed');
        $service->transition($p, 'locked');
        $this->expectException(ValidationException::class);
        $service->transition($p->fresh(), 'open');
    }

    public function test_generate_year_is_idempotent(): void
    {
        $company = $this->makeCompany();
        $service = app(FiscalPeriodService::class);

        $this->assertSame(12, $service->generateYear($company, 2030));
        $this->assertSame(0, $service->generateYear($company, 2030));
        $this->assertSame(12, FiscalPeriod::where(['company_id' => $company->id, 'year' => 2030])->count());
        $this->assertSame('2030-02-28', FiscalPeriod::where(['company_id' => $company->id, 'year' => 2030, 'number' => 2])->first()->ends_on->toDateString());
    }
}
