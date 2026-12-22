<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankReconciliation;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Matches a bank account's ledger to the bank statement. A line the bank has shown is "cleared"; the rest are
 * still in transit (deposits not yet credited, checks not yet cashed). Done only when the difference is zero.
 */
class BankReconciler
{
    /** Cash in bank accounts, as in the CDA chart. */
    public const PREFIX = '1113';

    public function __construct(private ActivityLogger $log) {}

    /** @return list<array{id: int, code: string, name: string}> */
    public function bankAccounts(): array
    {
        return array_values(Account::where('code', 'like', self::PREFIX.'_')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])
            ->map(fn (Account $a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name])->all());
    }

    /**
     * Where the account stands: what the bank has already cleared, and the lines still open up to the statement date.
     *
     * @return array{cleared: numeric-string, book: numeric-string, last: string|null, lines: list<array{id: int, date: string, journal: string, memo: string|null, debit: string, credit: string}>}
     */
    public function position(Company $company, Account $account, CarbonImmutable $upTo): array
    {
        $cleared = $this->lines($company, $account)->whereHas('reconciled')->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->toBase()->first();
        $book = $this->lines($company, $account)->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->toBase()->first();
        $open = $this->lines($company, $account)->whereDoesntHave('reconciled')->whereDate('entry_date', '<=', $upTo->toDateString())
            ->with('entry:id,number')->orderBy('entry_date')->orderBy('id')->get();

        return [
            'cleared' => bcsub($this->amount($cleared?->d), $this->amount($cleared?->c), 2),
            'book' => bcsub($this->amount($book?->d), $this->amount($book?->c), 2),
            'last' => BankReconciliation::withoutGlobalScopes()->where(['company_id' => $company->id, 'account_id' => $account->id])->orderByDesc('statement_date')->first()?->statement_date->toDateString(),
            'lines' => array_values($open->map(fn (JournalLine $l) => [
                'id' => $l->id, 'date' => $l->entry_date->toDateString(), 'journal' => $l->entry->number ?? '', 'memo' => $l->memo, 'debit' => $this->amount($l->debit), 'credit' => $this->amount($l->credit),
            ])->all()),
        ];
    }

    /**
     * @param  list<int>  $lineIds  the journal lines the statement shows
     */
    public function complete(Company $company, User $user, Account $account, CarbonImmutable $date, string $statementBalance, array $lineIds): BankReconciliation
    {
        $statementBalance = $this->amount($statementBalance);
        $lineIds = array_values(array_unique($lineIds));
        $position = $this->position($company, $account, $date);
        $open = collect($position['lines'])->keyBy('id');
        $change = '0.00';
        foreach ($lineIds as $id) {
            $line = $open->get($id) ?? throw new JournalException('One of the ticked lines is already cleared, dated after the statement, or not on this account.');
            $change = bcadd($change, bcsub($this->amount($line['debit']), $this->amount($line['credit']), 2), 2);
        }
        $difference = bcsub($statementBalance, bcadd($position['cleared'], $change, 2), 2);
        if (bccomp($difference, '0', 2) !== 0) {
            throw new JournalException('The statement balance does not match the cleared lines. The difference is ₱'.number_format((float) $difference, 2).'.');
        }
        if ($lineIds === [] && bccomp($statementBalance, '0', 2) === 0 && bccomp($position['cleared'], '0', 2) === 0) {
            throw new JournalException('Tick the lines the bank statement shows.');
        }

        return DB::transaction(function () use ($company, $user, $account, $date, $statementBalance, $lineIds) {
            $rec = BankReconciliation::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'account_id' => $account->id, 'statement_date' => $date->toDateString(),
                'statement_balance' => $statementBalance, 'cleared_count' => count($lineIds), 'created_by' => $user->id,
            ]);
            foreach ($lineIds as $id) {
                $rec->lines()->create(['journal_line_id' => $id]);
            }
            $this->log->log('bank_reconciliation.completed', "Reconciled {$account->code} to {$date->toDateString()}", $rec, company: $company, userId: $user->id);

            return $rec;
        });
    }

    /** @return numeric-string */
    private function amount(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return is_numeric($text) ? bcadd($text, '0', 2) : '0.00';
    }

    /** @return Builder<JournalLine> */
    private function lines(Company $company, Account $account): Builder
    {
        return JournalLine::withoutGlobalScopes()->where(['company_id' => $company->id, 'account_id' => $account->id]);
    }
}
