<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\DocumentSequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Gap-free PREFIX-YYYY-NNNN numbers, one counter per company, prefix and year. */
class DocumentNumberGenerator
{
    public function next(Company $company, string $prefix, ?CarbonInterface $date = null): string
    {
        $prefix = strtoupper($prefix);
        if (! array_key_exists($prefix, config('modules.document_prefixes'))) {
            throw new InvalidArgumentException("Unknown document prefix [{$prefix}].");
        }
        $year = ($date ?? now($company->timezone))->year;

        return DB::transaction(function () use ($company, $prefix, $year) {
            $keys = ['company_id' => $company->id, 'prefix' => $prefix, 'year' => $year];
            DocumentSequence::firstOrCreate($keys, ['last_number' => 0]);
            // Atomic increment, then read back inside the same transaction.
            DocumentSequence::where($keys)->increment('last_number');
            $n = DocumentSequence::where($keys)->value('last_number');

            return $this->format($prefix, $year, $n);
        });
    }

    public function format(string $prefix, int $year, int $number): string
    {
        return sprintf('%s-%d-%04d', $prefix, $year, $number);
    }
}
