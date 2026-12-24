<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Models\Company;
use App\Modules\Purchasing\Models\Requisition;
use Illuminate\Validation\ValidationException;

/**
 * Which department a requisition is for. With Employees on, it is one of Employees' departments (asked through the
 * Foundation contract); with it off, it is typed in. Either way the name is kept on the requisition.
 */
class RequisitionDepartments
{
    public function __construct(private EmployeeDirectory $employees) {}

    /**
     * The departments to pick from, or null when Employees is off and the department is typed.
     *
     * @return list<array{id: int, name: string}>|null
     */
    public function choices(Company $company, ?Requisition $current = null): ?array
    {
        if (! $this->employees->enabledFor($company)) {
            return null;
        }
        $choices = $this->employees->departments($company);
        // A department switched off since keeps showing on the requisitions that already name it.
        if ($current?->department_id !== null && ! in_array($current->department_id, array_column($choices, 'id'), true)) {
            $choices[] = ['id' => $current->department_id, 'name' => $current->department];
        }

        return $choices;
    }

    /**
     * @param  array<string, mixed>  $data  the request's department_id (picked) or department (typed)
     * @return array{department_id: int|null, department: string}
     */
    public function resolve(Company $company, array $data, ?Requisition $current = null): array
    {
        $choices = $this->choices($company, $current);
        if ($choices === null) {
            $name = trim(is_string($data['department'] ?? null) ? $data['department'] : '');
            if ($name === '') {
                throw ValidationException::withMessages(['department' => 'Enter the department asking for the goods.']);
            }

            return ['department_id' => null, 'department' => $name];
        }
        $id = is_numeric($data['department_id'] ?? null) ? (int) $data['department_id'] : null;
        foreach ($choices as $d) {
            if ($d['id'] === $id) {
                return ['department_id' => $d['id'], 'department' => $d['name']];
            }
        }

        throw ValidationException::withMessages(['department_id' => $choices === [] ? 'Add departments under Employees › Departments first.' : 'Choose the department asking for the goods.']);
    }
}
