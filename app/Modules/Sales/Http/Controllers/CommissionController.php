<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Http\Concerns\ReportsSalesRuleBreaks;
use App\Modules\Sales\Models\Commission;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\CommissionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CommissionController extends Controller
{
    use ReportsSalesRuleBreaks, ResolvesCompany;

    public function __construct(private CommissionService $service) {}

    public function index(): Response
    {
        $company = $this->company();

        return Inertia::render('sales/Commissions', [
            'commissions' => Commission::with('salesperson:id,name')->withCount('lines')->orderByDesc('month')->orderByDesc('id')->paginate(20)->through(fn (Commission $c) => [
                'id' => $c->id, 'person' => $c->salesperson->name ?? '', 'month' => $c->month->format('Y-m'), 'net_sales' => (string) $c->net_sales, 'units' => (string) $c->units,
                'amount' => (string) $c->amount, 'status' => $c->status, 'lines' => $c->lines_count, 'journal' => $c->journal_number, 'paid_on' => $c->paid_on?->toDateString(),
            ]),
            'people' => Salesperson::where('is_active', true)->whereNotNull('commission_plan_id')->orderBy('name')->get(['id', 'name']),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate(['salesperson_id' => ['required', 'integer', Rule::exists('salespeople', 'id')->where('company_id', $company->id)], 'month' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $person = Salesperson::query()->whereKey($data['salesperson_id'])->firstOrFail();
        $commission = $this->guard(fn () => $this->service->generate($company, $this->user($request), $person, CarbonImmutable::parse($data['month'].'-01', $company->timezone)), 'salesperson_id');
        Toast::success('Commission worked out: ₱'.number_format((float) $commission->amount, 2).'.');

        return back();
    }

    public function approve(Request $request, Commission $commission): RedirectResponse
    {
        $this->guard(fn () => $this->service->approve($this->company(), $this->user($request), $commission));
        Toast::success('Commission approved.');

        return back();
    }

    public function pay(Request $request, Commission $commission): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date'], 'account' => ['required', 'regex:/^\d{5}$/']]);
        $company = $this->company();
        $this->guard(fn () => $this->service->pay($company, $this->user($request), $commission, CarbonImmutable::parse($data['paid_on'], $company->timezone), $data['account']), 'account');
        Toast::success('Commission paid.');

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
