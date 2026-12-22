<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\FiscalPeriodService;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FiscalPeriodController extends Controller
{
    public function __construct(private CurrentCompany $current, private FiscalPeriodService $service) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $years = $company->periods()->distinct()->orderByDesc('year')->pluck('year');
        $year = (int) $request->query('year', $years->first() ?? now($company->timezone)->year);

        return Inertia::render('foundation/Periods', [
            'year' => $year,
            'years' => $years,
            'periods' => $company->periods()->where('year', $year)->orderBy('number')->get()->map(fn (FiscalPeriod $p) => [
                'id' => $p->id, 'number' => $p->number, 'starts_on' => $p->starts_on->toDateString(),
                'ends_on' => $p->ends_on->toDateString(), 'status' => $p->status,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2100']]);
        $created = $this->service->generateYear($this->company(), $data['year']);

        Toast::success($created ? "Fiscal year {$data['year']} generated." : 'That year already exists.');

        return redirect()->route('foundation.periods.index', ['year' => $data['year']]);
    }

    public function update(Request $request, FiscalPeriod $period): RedirectResponse
    {
        abort_unless($period->company_id === $this->company()->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in([FiscalPeriod::OPEN, FiscalPeriod::CLOSED, FiscalPeriod::LOCKED])]]);
        $this->service->transition($period, $data['status']);

        Toast::success('Period updated.');

        return back();
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(409, 'Create or select a company first.');
    }
}
