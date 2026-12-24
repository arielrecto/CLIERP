<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\Department;
use App\Modules\Employees\Models\Employee;
use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;

/** The answer Employees gives to other modules through the Foundation contract. */
class EmployeeRegistry implements EmployeeDirectory
{
    public function __construct(private CompanyModules $modules) {}

    public function enabledFor(Company $company): bool
    {
        return $this->modules->isEnabled($company, 'employees');
    }

    public function active(Company $company): array
    {
        if (! $this->enabledFor($company)) {
            return [];
        }

        return array_values(Employee::withoutGlobalScopes()->where('company_id', $company->id)->where('status', '!=', 'resigned')->orderBy('name')->get()
            ->map(fn (Employee $e) => ['id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'position' => $e->job_title])->all());
    }

    public function departments(Company $company): array
    {
        if (! $this->enabledFor($company)) {
            return [];
        }

        return array_values(Department::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Department $d) => ['id' => $d->id, 'name' => $d->name])->all());
    }

    public function forContacts(Company $company, array $contactIds): array
    {
        if ($contactIds === [] || ! $this->enabledFor($company)) {
            return [];
        }

        $found = [];
        foreach (Employee::withoutGlobalScopes()->where('company_id', $company->id)->whereIn('contact_id', $contactIds)->get() as $e) {
            if ($e->contact_id !== null) {
                $found[$e->contact_id] = ['id' => $e->id, 'code' => $e->code, 'name' => $e->name];
            }
        }

        return $found;
    }
}
