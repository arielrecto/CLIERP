<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Foundation\Models\Company;
use Carbon\CarbonInterface;

/**
 * Profit and loss, balance sheet and an indirect cash flow, all read from the general ledger.
 * Account classes follow the CDA chart: 1 assets, 2 liabilities, 3 equity, 4 revenue, 5 cost of goods sold,
 * 6 cost of services, 7 expenses, 8 other items.
 */
class FinancialStatements
{
    /** Cash and cash equivalents. */
    public const CASH_PREFIX = '111';

    /**
     * Revenue less cost and expenses for the period.
     *
     * @return array{revenue: list<array{code: string, name: string, amount: numeric-string}>, cost: list<array{code: string, name: string, amount: numeric-string}>, expenses: list<array{code: string, name: string, amount: numeric-string}>, other: list<array{code: string, name: string, amount: numeric-string}>, totals: array{revenue: numeric-string, cost: numeric-string, gross: numeric-string, expenses: numeric-string, other: numeric-string, net: numeric-string}}
     */
    public function profitAndLoss(Company $company, ?CarbonInterface $from, CarbonInterface $to): array
    {
        $groups = ['revenue' => [], 'cost' => [], 'expenses' => [], 'other' => []];
        $totals = ['revenue' => '0.00', 'cost' => '0.00', 'expenses' => '0.00', 'other' => '0.00'];
        foreach ($this->movement($company, $from, $to) as $m) {
            $class = $m['account']->class;
            if ($class < 4) {
                continue;
            }
            // Income is shown positive, costs positive, "other" is net of gains and charges.
            $key = match (true) {
                $class === 4 => 'revenue', in_array($class, [5, 6], true) => 'cost', $class === 7 => 'expenses', default => 'other',
            };
            $amount = $key === 'revenue' || $key === 'other' ? bcsub($m['credit'], $m['debit'], 2) : bcsub($m['debit'], $m['credit'], 2);
            if (bccomp($amount, '0', 2) === 0) {
                continue;
            }
            $groups[$key][] = ['code' => $m['account']->code, 'name' => $m['account']->name, 'amount' => $amount];
            $totals[$key] = bcadd($totals[$key], $amount, 2);
        }
        $gross = bcsub($totals['revenue'], $totals['cost'], 2);

        return $groups + ['totals' => $totals + ['gross' => $gross, 'net' => bcadd(bcsub($gross, $totals['expenses'], 2), $totals['other'], 2)]];
    }

    /**
     * What the business owns, owes and is worth on a date. Profit not yet closed to equity is shown as its own line.
     *
     * @return array{assets: list<array{code: string, name: string, amount: numeric-string}>, liabilities: list<array{code: string, name: string, amount: numeric-string}>, equity: list<array{code: string, name: string, amount: numeric-string}>, totals: array{assets: numeric-string, liabilities: numeric-string, equity: numeric-string, earnings: numeric-string, balanced: bool}}
     */
    public function balanceSheet(Company $company, CarbonInterface $asOf): array
    {
        $sections = ['assets' => [], 'liabilities' => [], 'equity' => []];
        $totals = ['assets' => '0.00', 'liabilities' => '0.00', 'equity' => '0.00'];
        $earnings = '0.00';
        foreach ($this->movement($company, null, $asOf, true) as $m) {
            $class = $m['account']->class;
            if ($class >= 4) {
                $earnings = bcadd($earnings, bcsub($m['credit'], $m['debit'], 2), 2);

                continue;
            }
            $key = [1 => 'assets', 2 => 'liabilities', 3 => 'equity'][$class] ?? null;
            if ($key === null) {
                continue;
            }
            $amount = $class === 1 ? bcsub($m['debit'], $m['credit'], 2) : bcsub($m['credit'], $m['debit'], 2);
            if (bccomp($amount, '0', 2) === 0) {
                continue;
            }
            $sections[$key][] = ['code' => $m['account']->code, 'name' => $m['account']->name, 'amount' => $amount];
            $totals[$key] = bcadd($totals[$key], $amount, 2);
        }
        $right = bcadd(bcadd($totals['liabilities'], $totals['equity'], 2), $earnings, 2);

        return $sections + ['totals' => $totals + ['earnings' => $earnings, 'balanced' => bccomp($totals['assets'], $right, 2) === 0]];
    }

    /**
     * Indirect cash flow: profit, adjusted by what moved in working capital, investing and financing accounts.
     * The result must equal the change in cash and bank accounts.
     *
     * @return array{net: numeric-string, operating: list<array{label: string, amount: numeric-string}>, investing: list<array{label: string, amount: numeric-string}>, financing: list<array{label: string, amount: numeric-string}>, totals: array{operating: numeric-string, investing: numeric-string, financing: numeric-string, change: numeric-string, cash_change: numeric-string, agrees: bool}}
     */
    public function cashFlow(Company $company, ?CarbonInterface $from, CarbonInterface $to): array
    {
        $net = $this->profitAndLoss($company, $from, $to)['totals']['net'];
        $sections = ['operating' => [], 'investing' => [], 'financing' => []];
        $totals = ['operating' => $net, 'investing' => '0.00', 'financing' => '0.00'];
        $cash = '0.00';
        foreach ($this->movement($company, $from, $to) as $m) {
            $account = $m['account'];
            if ($account->class > 3) {
                continue;
            }
            $change = bcsub($m['debit'], $m['credit'], 2); // debit movement
            if (str_starts_with($account->code, self::CASH_PREFIX)) {
                $cash = bcadd($cash, $change, 2);

                continue;
            }
            $effect = bcmul($change, '-1', 2); // money in when an asset falls or a liability rises
            if (bccomp($effect, '0', 2) === 0) {
                continue;
            }
            $key = match (true) {
                str_starts_with($account->code, '11') || str_starts_with($account->code, '21') => 'operating',
                $account->class === 1 => 'investing',
                default => 'financing',
            };
            $sections[$key][] = ['label' => (bccomp($effect, '0', 2) > 0 ? 'Decrease in ' : 'Increase in ').$account->name, 'amount' => $effect];
            $totals[$key] = bcadd($totals[$key], $effect, 2);
        }
        $change = bcadd(bcadd($totals['operating'], $totals['investing'], 2), $totals['financing'], 2);

        return ['net' => $net] + $sections + ['totals' => $totals + ['change' => $change, 'cash_change' => $cash, 'agrees' => bccomp($change, $cash, 2) === 0]];
    }

    /**
     * Debits and credits per account in a date range.
     *
     * @return list<array{account: Account, debit: numeric-string, credit: numeric-string}>
     */
    private function movement(Company $company, ?CarbonInterface $from, CarbonInterface $to, bool $withClosing = false): array
    {
        $q = JournalLine::withoutGlobalScopes()->where('company_id', $company->id)->whereDate('entry_date', '<=', $to);
        if (! $withClosing) {
            // The year-end entry moves profit into equity; the income statement and cash flow must not see it.
            $q->whereNotIn('journal_entry_id', fn ($sub) => $sub->select('id')->from('journal_entries')->where('company_id', $company->id)->where('source', YearEndClose::SOURCE));
        }
        if ($from) {
            $q->whereDate('entry_date', '>=', $from);
        }
        $sums = $q->toBase()->groupBy('account_id')->selectRaw('account_id, SUM(debit) as d, SUM(credit) as c')->get()->keyBy('account_id');
        $rows = [];
        foreach (Account::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get() as $account) {
            $sum = $sums->get($account->id);
            if ($sum) {
                $rows[] = ['account' => $account, 'debit' => $this->money($sum->d), 'credit' => $this->money($sum->c)];
            }
        }

        return $rows;
    }

    /** @return numeric-string */
    private function money(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
