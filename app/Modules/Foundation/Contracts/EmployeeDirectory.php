<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What other modules may ask of Employees: who works here. Nothing else about an employee leaves the module. */
interface EmployeeDirectory
{
    public function enabledFor(Company $company): bool;

    /** @return list<array{id: int, code: string, name: string, position: string|null}> */
    public function active(Company $company): array;

    /**
     * Which employee, if any, each of these contacts is.
     *
     * @param  list<int>  $contactIds
     * @return array<int, array{id: int, code: string, name: string}> keyed by contact id
     */
    public function forContacts(Company $company, array $contactIds): array;
}
