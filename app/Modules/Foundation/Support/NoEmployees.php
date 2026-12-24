<?php

namespace App\Modules\Foundation\Support;

use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Models\Company;

/** Used when Employees is not installed, so Sales and others still work alone. */
final class NoEmployees implements EmployeeDirectory
{
    public function enabledFor(Company $company): bool
    {
        return false;
    }

    public function active(Company $company): array
    {
        return [];
    }

    public function departments(Company $company): array
    {
        return [];
    }

    public function forContacts(Company $company, array $contactIds): array
    {
        return [];
    }
}
