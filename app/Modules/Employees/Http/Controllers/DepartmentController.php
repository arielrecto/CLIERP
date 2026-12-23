<?php

namespace App\Modules\Employees\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employees\Models\Department;
use App\Modules\Employees\Models\Employee;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(): Response
    {
        $this->company();
        $departments = Department::with('manager:id,name')->withCount(['employees as head' => fn ($e) => $e->where('status', '!=', 'resigned')])->orderBy('name')->get();
        $largest = $departments->sortByDesc(fn (Department $d) => (int) $d->getAttribute('head'))->first();

        return Inertia::render('employees/Departments', [
            'kpis' => [
                'departments' => $departments->count(), 'employees' => (int) $departments->sum(fn (Department $d) => (int) $d->getAttribute('head')), 'open_positions' => (int) $departments->sum('open_positions'),
                'largest' => $largest !== null && (int) $largest->getAttribute('head') > 0 ? $largest->name : null,
            ],
            'departments' => $departments->map(fn (Department $d) => [
                'id' => $d->id, 'name' => $d->name, 'division' => $d->division, 'manager_id' => $d->manager_id, 'manager' => $d->manager->name ?? null,
                'head' => (int) $d->getAttribute('head'), 'open_positions' => $d->open_positions, 'responsibilities' => $d->responsibilities, 'is_active' => $d->is_active,
            ])->all(),
            'managers' => Employee::where('status', '!=', 'resigned')->orderBy('name')->get(['id', 'name'])->all(),
        ]);
    }

    /** A blank department on the same sheet; Save adds it. */
    public function create(): Response
    {
        $this->company();

        return Inertia::render('employees/Department', [
            'department' => null, 'managers' => Employee::where('status', '!=', 'resigned')->orderBy('name')->get(['id', 'name'])->all(),
        ]);
    }

    public function show(Department $department): Response
    {
        $this->company();
        $department->load('manager:id,name');
        $staff = Employee::where('department_id', $department->id)->where('status', '!=', 'resigned')->orderBy('name')->get(['id', 'code', 'name', 'job_title']);

        return Inertia::render('employees/Department', [
            'department' => [
                'id' => $department->id, 'name' => $department->name, 'division' => $department->division, 'manager_id' => $department->manager_id, 'manager' => $department->manager->name ?? null,
                'open_positions' => $department->open_positions, 'responsibilities' => $department->responsibilities, 'is_active' => $department->is_active,
                'staff' => $staff->map(fn (Employee $e) => ['id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'job_title' => $e->job_title])->all(),
            ],
            'managers' => Employee::where('status', '!=', 'resigned')->orderBy('name')->get(['id', 'name'])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $department = Department::create($this->validated($request) + ['company_id' => $this->company()->id]);
        $this->log->log('department.created', "Added department {$department->name}", $department);
        Toast::success('Department added.');

        return redirect("/employees/departments/{$department->id}");
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));
        Toast::success('Department saved.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Department $department = null): array
    {
        $company = $this->company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('departments', 'name')->where('company_id', $company->id)->ignore($department?->id)],
            'division' => ['nullable', 'string', 'max:80'], 'manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('company_id', $company->id)],
            'open_positions' => ['nullable', 'integer', 'min:0', 'max:999'], 'responsibilities' => ['nullable', 'string', 'max:500'], 'is_active' => ['nullable', 'boolean'],
        ]);
        $data['open_positions'] ??= 0;
        $data['is_active'] ??= true;

        return $data;
    }
}
