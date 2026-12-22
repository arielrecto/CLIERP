<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankReconciliation;
use App\Modules\Accounting\Services\BankReconciler;
use App\Modules\Accounting\Services\JournalException;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BankReconciliationController extends Controller
{
    use ResolvesCompany;

    public function __construct(private BankReconciler $reconciler) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $banks = $this->reconciler->bankAccounts();
        $selected = collect($banks)->firstWhere('code', (string) $request->query('account')) ?? ($banks[0] ?? null);
        $asOf = $this->date($request->query('as_of')) ?? CarbonImmutable::now($company->timezone);
        $position = $selected ? $this->reconciler->position($company, Account::findOrFail($selected['id']), $asOf) : null;

        return Inertia::render('accounting/BankReconciliation', [
            'banks' => $banks, 'account' => $selected, 'as_of' => $asOf->toDateString(), 'position' => $position,
            'history' => BankReconciliation::with('account:id,code,name')->orderByDesc('statement_date')->orderByDesc('id')->limit(10)->get()->map(fn (BankReconciliation $r) => [
                'id' => $r->id, 'account' => ($r->account->code ?? '').' · '.($r->account->name ?? ''), 'date' => $r->statement_date->toDateString(), 'balance' => (string) $r->statement_balance, 'cleared' => $r->cleared_count,
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer'], 'statement_date' => ['required', 'date'], 'statement_balance' => ['required', 'numeric', 'min:-999999999999', 'max:999999999999'],
            'lines' => ['array'], 'lines.*' => ['integer'],
        ]);
        $company = $this->company();
        $account = Account::query()->whereKey($data['account_id'])->where('code', 'like', BankReconciler::PREFIX.'_')->firstOrFail();
        try {
            $rec = $this->reconciler->complete($company, $request->user() ?? abort(401), $account, CarbonImmutable::parse($data['statement_date'], $company->timezone), (string) $data['statement_balance'], array_values(array_map('intval', $data['lines'] ?? [])));
        } catch (JournalException|PeriodLockedException $e) {
            throw ValidationException::withMessages(['statement_balance' => $e->getMessage()]);
        }
        Toast::success("Reconciled {$account->code} to {$rec->statement_date->toDateString()}.");

        return back();
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value) : null;
    }
}
