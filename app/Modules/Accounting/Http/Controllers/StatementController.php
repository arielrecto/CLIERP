<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\FinancialStatements;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatementController extends Controller
{
    use ResolvesCompany;

    public function __construct(private FinancialStatements $statements) {}

    /** One page, three statements: they share the period and are read together. */
    public function index(Request $request): Response
    {
        $company = $this->company();
        $tab = in_array($request->query('tab'), ['profit-loss', 'balance-sheet', 'cash-flow'], true) ? (string) $request->query('tab') : 'profit-loss';
        $now = CarbonImmutable::now($company->timezone);
        $to = $this->date($request->query('to')) ?? $now;
        $from = $this->date($request->query('from')) ?? $to->startOfYear();

        return Inertia::render('accounting/Statements', [
            'tab' => $tab, 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'profitLoss' => $tab === 'profit-loss' ? $this->statements->profitAndLoss($company, $from, $to) : null,
            'balanceSheet' => $tab === 'balance-sheet' ? $this->statements->balanceSheet($company, $to) : null,
            'cashFlow' => $tab === 'cash-flow' ? $this->statements->cashFlow($company, $from, $to) : null,
        ]);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value) : null;
    }
}
