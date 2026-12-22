<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\FiscalPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class FiscalPeriodService
{
    /** Allowed moves. Locked is final. */
    private const TRANSITIONS = [
        FiscalPeriod::OPEN => [FiscalPeriod::CLOSED],
        FiscalPeriod::CLOSED => [FiscalPeriod::OPEN, FiscalPeriod::LOCKED],
        FiscalPeriod::LOCKED => [],
    ];

    public function __construct(private ActivityLogger $log) {}

    /** Creates twelve calendar-month periods; safe to call again. */
    public function generateYear(Company $company, int $year): int
    {
        $created = 0;
        for ($m = 1; $m <= 12; $m++) {
            $start = CarbonImmutable::create($year, $m, 1);
            $period = FiscalPeriod::firstOrCreate(
                ['company_id' => $company->id, 'year' => $year, 'number' => $m],
                ['starts_on' => $start, 'ends_on' => $start->endOfMonth(), 'status' => FiscalPeriod::OPEN],
            );
            $created += (int) $period->wasRecentlyCreated;
        }
        if ($created) {
            $this->log->log('period.generated', "Generated fiscal year {$year}", company: $company);
        }

        return $created;
    }

    public function transition(FiscalPeriod $period, string $to): FiscalPeriod
    {
        if (! in_array($to, self::TRANSITIONS[$period->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "A {$period->status} period cannot become {$to}."]);
        }
        $from = $period->status;
        $period->update(['status' => $to]);
        $this->log->log('period.'.$to, "Period {$period->year}-{$period->number} {$from} → {$to}", $period, company: $period->company);

        return $period;
    }
}
