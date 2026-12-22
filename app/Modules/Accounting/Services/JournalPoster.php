<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Services\PeriodGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only way anything reaches the general ledger. Every journal balances to the centavo, falls in a
 * postable period, gets a gap-free JV number and is written inside one transaction.
 */
class JournalPoster
{
    public function __construct(
        private PeriodGuard $periods,
        private DocumentNumberGenerator $numbers,
        private ActivityLogger $log,
    ) {}

    public function post(Company $company, JournalDraft $draft, ?User $user = null): JournalEntry
    {
        if ($draft->idempotencyKey !== null) {
            $existing = JournalEntry::withoutGlobalScopes()->where(['company_id' => $company->id, 'idempotency_key' => $draft->idempotencyKey])->first();
            if ($existing) {
                return $existing;
            }
        }

        $lines = $this->normalise($company, $draft);
        $this->periods->assertPostable($company, $draft->date, $user);

        return DB::transaction(function () use ($company, $draft, $lines, $user) {
            $entry = JournalEntry::create([
                'company_id' => $company->id,
                'number' => $this->numbers->next($company, 'JV', $draft->date),
                'entry_date' => $draft->date->toDateString(),
                'memo' => $draft->memo,
                'source' => $draft->source,
                'idempotency_key' => $draft->idempotencyKey,
                'posted_by' => $user?->id,
            ]);
            $this->writeLines($entry, $company, $lines);
            $this->log->log('journal.posted', "Posted {$entry->number}: {$draft->memo}", $entry, company: $company, userId: $user?->id);

            return $entry->load('lines.account');
        });
    }

    /** Posts the mirror image of an entry, dated in an open period, and links the two. */
    public function reverse(JournalEntry $entry, CarbonImmutable $date, ?User $user = null, ?string $memo = null): JournalEntry
    {
        $company = Company::query()->findOrFail($entry->company_id);
        if ($entry->reversed_by_id !== null) {
            throw new JournalException("{$entry->number} has already been reversed.");
        }
        if ($entry->reverses_id !== null) {
            throw new JournalException('A reversing entry cannot itself be reversed. Post a new journal instead.');
        }
        $this->periods->assertPostable($company, $date, $user);

        return DB::transaction(function () use ($entry, $company, $date, $user, $memo) {
            $entry->loadMissing('lines');
            $reversal = JournalEntry::create([
                'company_id' => $company->id,
                'number' => $this->numbers->next($company, 'JV', $date),
                'entry_date' => $date->toDateString(),
                'memo' => $memo ?: "Reversal of {$entry->number}",
                'source' => $entry->source,
                'reverses_id' => $entry->id,
                'posted_by' => $user?->id,
            ]);
            $mirrored = $entry->lines->map(fn ($l) => ['account_id' => $l->account_id, 'debit' => (string) $l->credit, 'credit' => (string) $l->debit, 'memo' => $l->memo])->all();
            $this->writeLines($reversal, $company, $mirrored);
            $entry->forceFill(['reversed_by_id' => $reversal->id])->save();
            $this->log->log('journal.reversed', "Reversed {$entry->number} with {$reversal->number}", $entry, company: $company, userId: $user?->id);

            return $reversal->load('lines.account');
        });
    }

    /**
     * @param  array<int, array{account_id: int, debit: string, credit: string, memo: string|null}>  $lines
     */
    private function writeLines(JournalEntry $entry, Company $company, array $lines): void
    {
        foreach ($lines as $line) {
            $entry->lines()->create($line + ['company_id' => $company->id, 'entry_date' => $entry->entry_date->toDateString()]);
        }
    }

    /**
     * Resolves account codes and checks every rule that does not need the database lock.
     *
     * @return list<array{account_id: int, debit: numeric-string, credit: numeric-string, memo: string|null}>
     */
    private function normalise(Company $company, JournalDraft $draft): array
    {
        if (trim($draft->memo) === '') {
            throw new JournalException('A journal needs a description.');
        }
        if (count($draft->lines) < 2) {
            throw new JournalException('A journal needs at least two lines.');
        }

        $accounts = Account::withoutGlobalScopes()->where('company_id', $company->id)
            ->whereIn('code', array_column($draft->lines, 'account'))->get()->keyBy('code');

        $out = [];
        $debits = $credits = '0.00';
        foreach ($draft->lines as $i => $line) {
            $n = $i + 1;
            $account = $accounts->get($line['account']);
            if (! $account) {
                throw new JournalException("Line {$n}: account {$line['account']} does not exist.");
            }
            if (! $account->is_active) {
                throw new JournalException("Line {$n}: account {$account->code} {$account->name} is inactive.");
            }
            $debit = $this->amount($line['debit'] ?? 0, $n);
            $credit = $this->amount($line['credit'] ?? 0, $n);
            if ((bccomp($debit, '0', 2) > 0) === (bccomp($credit, '0', 2) > 0)) {
                throw new JournalException("Line {$n}: enter either a debit or a credit, not both and not neither.");
            }
            $debits = bcadd($debits, $debit, 2);
            $credits = bcadd($credits, $credit, 2);
            $out[] = ['account_id' => $account->id, 'debit' => $debit, 'credit' => $credit, 'memo' => $line['memo'] ?? null];
        }

        if (bccomp($debits, $credits, 2) !== 0) {
            throw new JournalException("Debits ({$debits}) must equal credits ({$credits}).");
        }

        return $out;
    }

    /** @return numeric-string */
    private function amount(mixed $value, int $line): string
    {
        $value = $value === null || $value === '' ? '0' : (string) $value;
        if (! is_numeric($value) || ! preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            throw new JournalException("Line {$line}: amounts are positive numbers with at most two decimals.");
        }

        return bcadd($value, '0', 2);
    }
}
