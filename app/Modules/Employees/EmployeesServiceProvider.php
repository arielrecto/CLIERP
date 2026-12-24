<?php

namespace App\Modules\Employees;

use App\Models\User;
use App\Modules\Employees\Models\Department;
use App\Modules\Employees\Models\Employee;
use App\Modules\Employees\Services\DashboardWidgets;
use App\Modules\Employees\Services\EmployeeRegistry;
use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use Illuminate\Support\ServiceProvider;

/** People, departments and profiles. Needs only Foundation; other modules reach it through EmployeeDirectory. */
class EmployeesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeeDirectory::class, EmployeeRegistry::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $types = $this->app->make(Attachables::class);
        $types->register('employee', Employee::class, 'employees.employees.view', 'employees.employees.manage');
        $types->register('department', Department::class, 'employees.departments.view', 'employees.departments.manage');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'employees',
            name: 'Employees',
            group: 'Operations',
            icon: 'users',
            navigation: [
                ['title' => 'Employees', 'icon' => 'users', 'href' => '/employees', 'permission' => 'employees.employees.view'],
                ['title' => 'Departments', 'icon' => 'building', 'href' => '/employees/departments', 'permission' => 'employees.departments.view'],
            ],
            permissions: ['employees.employees.view', 'employees.employees.manage', 'employees.departments.view', 'employees.departments.manage', 'employees.payroll.view', 'employees.payroll.manage'],
            dashboard: fn (Company $company, User $user) => $this->app->make(DashboardWidgets::class)->for($company),
            dashboardPermission: 'employees.employees.view',
        ));
    }
}
