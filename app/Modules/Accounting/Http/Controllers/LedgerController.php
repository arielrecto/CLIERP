<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Services\InventoryReconciliation;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LedgerController extends Controller
{
    use ResolvesCompany;

    public function __construct(private LedgerReport $report, private InventoryReconciliation $reconciliation) {}

    public function account(Request $request): Response
    {
        $company = $this->company();
        $accounts = Account::orderBy('code')->get(['id', 'code', 'name', 'normal_balance']);
        $selected = $accounts->firstWhere('code', (string) $request->query('account')) ?? $accounts->first();
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        return Inertia::render('accounting/AccountLedger', [
            'accounts' => $accounts->map(fn ($a) => ['code' => $a->code, 'name' => $a->name]),
            'filters' => ['account' => $selected?->code, 'from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'account' => $selected ? ['code' => $selected->code, 'name' => $selected->name, 'normal_balance' => $selected->normal_balance] : null,
            'ledger' => $selected ? $this->report->accountLedger($company, $selected, $from, $to) : null,
        ]);
    }

    public function trialBalance(Request $request): Response
    {
        $company = $this->company();
        $asOf = $this->date($request->query('as_of')) ?? CarbonImmutable::now($company->timezone);

        return Inertia::render('accounting/TrialBalance', [
            'asOf' => $asOf->toDateString(),
            'trial' => $this->report->trialBalance($company, $asOf),
            'reconciliation' => $this->reconciliation->check($company, $asOf),
        ]);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value) : null;
    }
}
