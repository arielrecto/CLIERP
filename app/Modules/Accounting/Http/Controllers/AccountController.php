<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(): Response
    {
        $company = $this->company();

        return Inertia::render('accounting/ChartOfAccounts', [
            'coaVersion' => $company->setting('coa_version'),
            'classes' => collect(Account::CLASSES)->map(fn ($name, $n) => ['number' => $n, 'name' => $name])->values(),
            'accounts' => Account::orderBy('code')->get(['id', 'code', 'name', 'class', 'normal_balance', 'is_active']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = Account::create($this->validated($request));
        $this->log->log('account.created', "Created account {$account->code} {$account->name}", $account);
        Toast::success('Account created.');

        return back();
    }

    /** The code is fixed once created: ledgers will point at it. Name, balance side and status can change. */
    public function update(Request $request, Account $account): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'normal_balance' => ['required', Rule::in(Account::BALANCES)],
            'is_active' => ['boolean'],
        ]);
        $account->update($data + ['is_active' => $data['is_active'] ?? true]);
        $this->log->log('account.updated', "Updated account {$account->code}", $account);
        Toast::success('Account saved.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $company = $this->company();
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{5}$/', Rule::unique('accounts', 'code')->where('company_id', $company->id)],
            'name' => ['required', 'string', 'max:160'],
            'normal_balance' => ['nullable', Rule::in(Account::BALANCES)],
            'is_active' => ['boolean'],
        ]);

        $class = Account::classOf($data['code']);
        if (! array_key_exists($class, Account::CLASSES)) {
            throw ValidationException::withMessages(['code' => 'The first digit must be 1 to 8 except 9 (assets, liabilities, equity, revenue, cost of goods sold, cost of services, expenses, other items).']);
        }

        return [
            'code' => $data['code'], 'name' => $data['name'], 'class' => $class,
            'normal_balance' => $data['normal_balance'] ?? Account::defaultBalance($class),
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
