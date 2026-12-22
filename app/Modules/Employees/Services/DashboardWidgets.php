<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\Employee;
use App\Modules\Foundation\Models\Company;

/** What Employees adds to the Dashboard. */
class DashboardWidgets
{
    /** @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>} */
    public function for(Company $company): array
    {
        $staff = Employee::withoutGlobalScopes()->where('company_id', $company->id)->where('status', '!=', 'resigned');
        $onLeave = (clone $staff)->where('status', 'on_leave')->count();

        return [
            'kpis' => [['label' => 'Employees', 'value' => (string) (clone $staff)->count(), 'note' => $onLeave.' on leave', 'icon' => 'users']],
            'attention' => [],
        ];
    }
}
