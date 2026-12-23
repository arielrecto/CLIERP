<?php

namespace App\Modules\Employees\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Employees\Models\Department;
use App\Modules\Employees\Models\Employee;
use App\Modules\Employees\Models\EmployeeEntry;
use App\Modules\Employees\Services\Contributions;
use App\Modules\Employees\Services\EmployeeCodes;
use App\Modules\Foundation\Contracts\ContactDirectory;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\PermissionChecker;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log, private EmployeeCodes $codes, private Contributions $contributions, private PermissionChecker $permissions, private ContactDirectory $contacts) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $q = trim((string) $request->query('q', ''));
        $department = (int) $request->query('department', 0);
        $today = now($company->timezone)->startOfDay();

        $all = Employee::query()->where('status', '!=', 'resigned');

        return Inertia::render('employees/Employees', [
            'filters' => ['q' => $q, 'department' => $department ?: null],
            'kpis' => [
                'employees' => (clone $all)->count(),
                'departments' => Department::where('is_active', true)->count(),
                'with_access' => (clone $all)->whereNotNull('user_id')->count(),
                'on_leave' => Employee::where('status', 'on_leave')->count(),
            ],
            'headcount' => Department::withCount(['employees as head' => fn (Builder $e) => $e->where('status', '!=', 'resigned')])->orderByDesc('head')->orderBy('name')->get()
                ->map(fn (Department $d) => ['id' => $d->id, 'name' => $d->name, 'count' => (int) $d->getAttribute('head')])->all(),
            'employees' => Employee::with(['department:id,name', 'manager:id,name'])
                ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")->orWhere('job_title', 'like', "%{$q}%")))
                ->when($department > 0, fn (Builder $w) => $w->where('department_id', $department))
                ->orderBy('name')->paginate(24)->withQueryString()
                ->through(fn (Employee $e) => $this->row($e, $today->toDateString())),
            'options' => $this->options(),
        ]);
    }

    /** A blank profile on the same sheet; Save hires the employee. */
    public function create(Request $request): Response
    {
        $company = $this->company();
        $sawPay = $request->user() !== null && $this->permissions->allows($request->user(), 'employees.payroll.manage', $company);

        return Inertia::render('employees/Profile', [
            'employee' => null, 'entries' => [], 'contributions' => null, 'options' => $this->options(), 'entryKinds' => EmployeeEntry::KINDS, 'canSeePay' => $sawPay,
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        $company = $this->company();
        $employee->load(['department:id,name', 'manager:id,name', 'entries']);
        $sawPay = $request->user() !== null && $this->permissions->allows($request->user(), 'employees.payroll.view', $company);

        return Inertia::render('employees/Profile', [
            'employee' => $this->profile($employee, $sawPay) + ['image' => $employee->imageData()],
            'entries' => $employee->entries->map(fn (EmployeeEntry $e) => [
                'id' => $e->id, 'kind' => $e->kind, 'title' => $e->title, 'organization' => $e->organization, 'period' => $e->period, 'detail' => $e->detail, 'level' => $e->level,
            ])->all(),
            'contributions' => $sawPay ? $this->contributions->estimate($employee->monthly_wage) : null,
            'options' => $this->options($employee),
            'entryKinds' => EmployeeEntry::KINDS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $this->validated($request, $company->id);
        $employee = DB::transaction(fn () => Employee::create($data + ['company_id' => $company->id, 'code' => $this->codes->next($company)]));
        $this->log->log('employee.created', "Added employee {$employee->code} {$employee->name}", $employee);
        Toast::success("Added {$employee->name} as {$employee->code}.");

        return redirect("/employees/{$employee->id}");
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee->company_id, $employee);
        $employee->update($data);
        $this->log->log('employee.updated', "Updated employee {$employee->code} {$employee->name}", $employee);
        Toast::success('Employee saved.');

        return back();
    }

    public function addEntry(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(EmployeeEntry::KINDS)], 'title' => ['required', 'string', 'max:120'], 'organization' => ['nullable', 'string', 'max:120'],
            'period' => ['nullable', 'string', 'max:40'], 'detail' => ['nullable', 'string', 'max:255'], 'level' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        if ($data['kind'] !== 'skill') {
            $data['level'] = null;
        }
        $employee->entries()->create($data + ['company_id' => $employee->company_id]);
        Toast::success('Added to the profile.');

        return back();
    }

    public function removeEntry(Employee $employee, EmployeeEntry $entry): RedirectResponse
    {
        abort_unless($entry->employee_id === $employee->id, 404);
        $entry->delete();
        Toast::success('Removed from the profile.');

        return back();
    }

    /** @return array<string, mixed> */
    private function row(Employee $e, string $today): array
    {
        return [
            'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'job_title' => $e->job_title, 'department' => $e->department->name ?? null,
            'type' => $e->employment_type, 'status' => $e->status, 'hired_on' => $e->hired_on->toDateString(), 'has_access' => $e->user_id !== null, 'today' => $today,
        ];
    }

    /** @return array<string, mixed> */
    private function profile(Employee $e, bool $withPay): array
    {
        $personal = [
            'birth_date' => $e->birth_date?->toDateString(), 'civil_status' => $e->civil_status, 'address' => $e->address,
            'emergency_name' => $e->emergency_name, 'emergency_relation' => $e->emergency_relation, 'emergency_phone' => $e->emergency_phone,
        ];
        $pay = $withPay ? ['monthly_wage' => $e->monthly_wage, 'tin' => $e->tin, 'sss_no' => $e->sss_no, 'philhealth_no' => $e->philhealth_no, 'pagibig_no' => $e->pagibig_no, 'bank_account' => $e->bank_account] : [];

        return [
            'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'department_id' => $e->department_id, 'department' => $e->department->name ?? null,
            'job_title' => $e->job_title, 'employment_type' => $e->employment_type, 'status' => $e->status, 'manager_id' => $e->manager_id, 'manager' => $e->manager->name ?? null,
            'hired_on' => $e->hired_on->toDateString(), 'separated_on' => $e->separated_on?->toDateString(), 'work_location' => $e->work_location,
            'email' => $e->email, 'phone' => $e->phone, 'tags' => $e->tags ?? [], 'user_id' => $e->user_id, 'contact_id' => $e->contact_id, 'can_see_pay' => $withPay,
        ] + $personal + $pay;
    }

    /** @return array<string, mixed> */
    private function options(?Employee $self = null): array
    {
        return [
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'managers' => Employee::where('status', '!=', 'resigned')->when($self, fn (Builder $w) => $w->whereKeyNot($self?->id))->orderBy('name')->get(['id', 'name'])->all(),
            'users' => $this->company()->users()->orderBy('name')->get(['users.id', 'users.name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'contacts' => $this->contacts->active($this->company()),
            'contacts_enabled' => $this->contacts->enabledFor($this->company()),
            'types' => Employee::TYPES, 'statuses' => Employee::STATUSES, 'civil' => Employee::CIVIL,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, int $companyId, ?Employee $employee = null): array
    {
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $companyId);
        $contactIds = array_column($this->contacts->active($this->company()), 'id');
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer', Rule::in($contactIds), Rule::unique('employees', 'contact_id')->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:120'], 'department_id' => ['nullable', 'integer', $own('departments')], 'job_title' => ['nullable', 'string', 'max:120'],
            'employment_type' => ['required', Rule::in(Employee::TYPES)], 'status' => ['required', Rule::in(Employee::STATUSES)],
            'manager_id' => ['nullable', 'integer', $own('employees'), Rule::notIn($employee === null ? [] : [$employee->id])], 'hired_on' => ['required', 'date'], 'separated_on' => ['nullable', 'date', 'after_or_equal:hired_on'],
            'work_location' => ['nullable', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:120'], 'phone' => ['nullable', 'string', 'max:40'],
            'tags' => ['nullable', 'array', 'max:10'], 'tags.*' => ['string', 'max:30'],
            'user_id' => ['nullable', 'integer', Rule::exists('company_user', 'user_id')->where('company_id', $companyId), Rule::unique('employees', 'user_id')->ignore($employee?->id)],
            'birth_date' => ['nullable', 'date', 'before:today'], 'civil_status' => ['nullable', Rule::in(Employee::CIVIL)], 'address' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'max:120'], 'emergency_relation' => ['nullable', 'string', 'max:60'], 'emergency_phone' => ['nullable', 'string', 'max:40'],
        ]);
        if ($data['status'] === 'resigned' && empty($data['separated_on'])) {
            $data['separated_on'] = now()->toDateString();
        }
        // Pay and government numbers change only for people allowed to manage payroll data.
        if ($request->user() !== null && $this->permissions->allows($request->user(), 'employees.payroll.manage', $this->company())) {
            $data += $request->validate([
                'monthly_wage' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'tin' => ['nullable', 'string', 'max:20'], 'sss_no' => ['nullable', 'string', 'max:20'],
                'philhealth_no' => ['nullable', 'string', 'max:20'], 'pagibig_no' => ['nullable', 'string', 'max:20'], 'bank_account' => ['nullable', 'string', 'max:60'],
            ]);
            $data['monthly_wage'] ??= 0;
        }

        return $data;
    }
}
