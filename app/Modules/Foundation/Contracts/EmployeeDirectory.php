<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What other modules may ask of Employees: who works here and in which departments. Nothing else leaves the module. */
interface EmployeeDirectory
{
    public function enabledFor(Company $company): bool;

    /** @return list<array{id: int, code: string, name: string, position: string|null}> */
    public function active(Company $company): array;

    /**
     * The company's active departments, for other modules that ask "which department?" (a purchase requisition).
     *
     * @return list<array{id: int, name: string}>
     */
    public function departments(Company $company): array;

    /**
     * Which employee, if any, each of these contacts is.
     *
     * @param  list<int>  $contactIds
     * @return array<int, array{id: int, code: string, name: string}> keyed by contact id
     */
    public function forContacts(Company $company, array $contactIds): array;
}
