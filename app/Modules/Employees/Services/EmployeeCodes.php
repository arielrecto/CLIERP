<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\Employee;
use App\Modules\Foundation\Models\Company;

/** Employee numbers run EMP-0001, EMP-0002 and so on, per company. */
class EmployeeCodes
{
    public function next(Company $company): string
    {
        $last = 0;
        foreach (Employee::withoutGlobalScopes()->where('company_id', $company->id)->pluck('code') as $code) {
            $last = max($last, (int) preg_replace('/\D/', '', $code));
        }

        return 'EMP-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
