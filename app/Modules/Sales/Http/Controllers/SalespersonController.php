<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Models\CommissionPlan;
use App\Modules\Sales\Models\Salesperson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SalespersonController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log, private EmployeeDirectory $employees) {}

    public function index(): Response
    {
        $this->company();

        return Inertia::render('sales/Salespeople', [
            'people' => Salesperson::with('plan:id,name')->orderBy('name')->get()->map(fn (Salesperson $p) => [
                'id' => $p->id, 'name' => $p->name, 'territory' => $p->territory, 'target' => (string) $p->monthly_target, 'plan_id' => $p->commission_plan_id, 'plan' => $p->plan->name ?? null, 'is_active' => $p->is_active, 'employee_id' => $p->employee_id,
            ]),
            'plans' => CommissionPlan::orderBy('name')->get()->map(fn (CommissionPlan $c) => [
                'id' => $c->id, 'name' => $c->name, 'kind' => $c->kind, 'rate' => (string) $c->rate, 'over_target_rate' => $c->over_target_rate, 'bonus' => $c->bonus, 'per_unit' => $c->per_unit, 'is_active' => $c->is_active,
            ]),
            'kinds' => CommissionPlan::KINDS,
            'employees' => $this->employees->active($this->company()),
        ]);
    }

    /** A blank salesperson on the same sheet; Save adds them. */
    public function create(): Response
    {
        $this->company();

        return Inertia::render('sales/SalespersonRecord', [
            'person' => null, 'plans' => CommissionPlan::where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(), 'employees' => $this->employees->active($this->company()),
        ]);
    }

    public function show(Salesperson $person): Response
    {
        $this->company();
        $person->load('plan:id,name');

        return Inertia::render('sales/SalespersonRecord', [
            'person' => [
                'id' => $person->id, 'name' => $person->name, 'territory' => $person->territory, 'target' => (string) $person->monthly_target, 'plan_id' => $person->commission_plan_id,
                'plan' => $person->plan->name ?? null, 'is_active' => $person->is_active, 'employee_id' => $person->employee_id,
            ],
            'plans' => CommissionPlan::where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'employees' => $this->employees->active($this->company()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $person = Salesperson::create($this->personData($request));
        $this->log->log('salesperson.created', "Added salesperson {$person->name}", $person);
        Toast::success('Salesperson added.');

        return redirect("/sales/salespeople/{$person->id}");
    }

    public function update(Request $request, Salesperson $person): RedirectResponse
    {
        $person->update($this->personData($request, $person));
        Toast::success('Salesperson saved.');

        return back();
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('commission_plans', 'name')->where('company_id', $this->company()->id)],
            'kind' => ['required', Rule::in(CommissionPlan::KINDS)], 'rate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'over_target_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'bonus' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'per_unit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $plan = CommissionPlan::create($data + ['rate' => 0, 'is_active' => true]);
        $this->log->log('commission_plan.created', "Created commission plan {$plan->name}", $plan);
        Toast::success('Commission plan created.');

        return back();
    }

    /** @return array<string, mixed> */
    private function personData(Request $request, ?Salesperson $person = null): array
    {
        $company = $this->company();

        $staff = collect($this->employees->active($company))->keyBy('id');
        $request->merge(['name' => trim((string) $request->input('name')) ?: ($staff[(int) $request->input('employee_id')]['name'] ?? '')]);

        $data = $request->validate([
            'employee_id' => ['nullable', 'integer', Rule::in($staff->keys()->all())],
            'name' => ['required', 'string', 'max:120', Rule::unique('salespeople', 'name')->where('company_id', $company->id)->ignore($person?->id)],
            'territory' => ['nullable', 'string', 'max:120'], 'monthly_target' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'commission_plan_id' => ['nullable', 'integer', Rule::exists('commission_plans', 'id')->where('company_id', $company->id)], 'is_active' => ['boolean'],
        ]);
        $data['monthly_target'] ??= 0;
        $data['is_active'] ??= true;

        return $data;
    }
}
