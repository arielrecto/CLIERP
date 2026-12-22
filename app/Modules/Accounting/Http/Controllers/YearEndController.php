<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\JournalException;
use App\Modules\Accounting\Services\YearEndClose;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class YearEndController extends Controller
{
    use ResolvesCompany;

    public function __construct(private YearEndClose $close) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $year = (int) $request->query('year', now($company->timezone)->year);

        return Inertia::render('accounting/YearEnd', ['year' => $year, 'checklist' => $this->close->checklist($company, $year), 'surplusAccount' => YearEndClose::SURPLUS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100']]);
        try {
            $entry = $this->close->close($this->company(), $request->user() ?? abort(401), (int) $data['year']);
        } catch (JournalException|PeriodLockedException $e) {
            throw ValidationException::withMessages(['year' => $e->getMessage()]);
        }
        Toast::success("Closed {$data['year']} with {$entry->number}.");

        return back();
    }
}
