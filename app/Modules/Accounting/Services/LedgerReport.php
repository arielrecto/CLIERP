<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Foundation\Models\Company;
use Carbon\CarbonInterface;

/** Reads the general ledger: one account's lines with a running balance, and the trial balance. */
class LedgerReport
{
    /**
     * @return array{opening: numeric-string, closing: numeric-string, debits: numeric-string, credits: numeric-string, rows: list<array<string, mixed>>}
     */
    public function accountLedger(Company $company, Account $account, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        $base = fn () => JournalLine::withoutGlobalScopes()->where(['company_id' => $company->id, 'account_id' => $account->id]);

        $opening = '0.00';
        if ($from) {
            $before = $base()->whereDate('entry_date', '<', $from)->toBase()->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')->first();
            $opening = $this->signed($account, $this->money($before?->d), $this->money($before?->c));
        }

        $query = $base()->with('entry:id,number,memo,reverses_id')->orderBy('entry_date')->orderBy('id');
        if ($from) {
            $query->whereDate('entry_date', '>=', $from);
        }
        if ($to) {
            $query->whereDate('entry_date', '<=', $to);
        }

        $running = $opening;
        $debits = $credits = '0.00';
        $rows = [];
        foreach ($query->get() as $line) {
            $running = bcadd($running, $this->signed($account, (string) $line->debit, (string) $line->credit), 2);
            $debits = bcadd($debits, (string) $line->debit, 2);
            $credits = bcadd($credits, (string) $line->credit, 2);
            $rows[] = [
                'id' => $line->id, 'date' => $line->entry_date->toDateString(), 'entry_id' => $line->journal_entry_id,
                'number' => $line->entry?->number, 'memo' => $line->memo ?: $line->entry?->memo,
                'debit' => (string) $line->debit, 'credit' => (string) $line->credit, 'balance' => $running,
            ];
        }

        return ['opening' => $opening, 'closing' => $running, 'debits' => $debits, 'credits' => $credits, 'rows' => $rows];
    }

    /**
     * Each account's net balance on its natural side; the two totals must match.
     *
     * @return array{rows: list<array{code: string, name: string, class: int, debit: numeric-string, credit: numeric-string}>, debit: numeric-string, credit: numeric-string}
     */
    public function trialBalance(Company $company, CarbonInterface $asOf): array
    {
        $sums = JournalLine::withoutGlobalScopes()->where('company_id', $company->id)->whereDate('entry_date', '<=', $asOf)
            ->toBase()->groupBy('account_id')->selectRaw('account_id, SUM(debit) as d, SUM(credit) as c')->get()->keyBy('account_id');

        $rows = [];
        $totalDebit = $totalCredit = '0.00';
        foreach (Account::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get() as $account) {
            $sum = $sums->get($account->id);
            if (! $sum) {
                continue;
            }
            $net = bcsub($this->money($sum->d), $this->money($sum->c), 2);
            $debit = bccomp($net, '0', 2) > 0 ? $net : '0.00';
            $credit = bccomp($net, '0', 2) < 0 ? bcmul($net, '-1', 2) : '0.00';
            $totalDebit = bcadd($totalDebit, $debit, 2);
            $totalCredit = bcadd($totalCredit, $credit, 2);
            $rows[] = ['code' => $account->code, 'name' => $account->name, 'class' => $account->class, 'debit' => $debit, 'credit' => $credit];
        }

        return ['rows' => $rows, 'debit' => $totalDebit, 'credit' => $totalCredit];
    }

    /**
     * Balance of one account on its normal side (debit-normal: debits − credits).
     *
     * @return numeric-string
     */
    public function balance(Company $company, string $code, ?CarbonInterface $asOf = null): string
    {
        $account = Account::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => $code])->first();
        if (! $account) {
            return '0.00';
        }
        $q = JournalLine::withoutGlobalScopes()->where(['company_id' => $company->id, 'account_id' => $account->id]);
        if ($asOf) {
            $q->whereDate('entry_date', '<=', $asOf);
        }
        $sum = $q->toBase()->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')->first();

        return $this->signed($account, $this->money($sum?->d), $this->money($sum?->c));
    }

    /**
     * @param  numeric-string  $debit
     * @param  numeric-string  $credit
     * @return numeric-string
     */
    private function signed(Account $account, string $debit, string $credit): string
    {
        return $account->normal_balance === 'debit' ? bcsub($debit, $credit, 2) : bcsub($credit, $debit, 2);
    }

    /** @return numeric-string */
    private function money(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
