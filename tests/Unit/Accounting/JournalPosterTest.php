<?php

namespace Tests\Unit\Accounting;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Services\JournalDraft;
use App\Modules\Accounting\Services\JournalException;
use App\Modules\Accounting\Services\JournalPoster;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Services\PeriodLockedException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class JournalPosterTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');

        return [$company, app(JournalPoster::class)];
    }

    private function draft(?array $lines = null, string $date = '2026-03-10', ?string $key = null): JournalDraft
    {
        return new JournalDraft(CarbonImmutable::parse($date), 'Sold goods', $lines ?? [
            ['account' => '11110', 'debit' => '1120.00'],
            ['account' => '40310', 'credit' => '1000.00'],
            ['account' => '21350', 'credit' => '120.00'],
        ], idempotencyKey: $key);
    }

    public function test_a_balanced_journal_posts_with_a_gap_free_number(): void
    {
        [$company, $poster] = $this->setUpCompany();

        $first = $poster->post($company, $this->draft());
        $second = $poster->post($company, $this->draft());

        $this->assertSame('JV-2026-0001', $first->number);
        $this->assertSame('JV-2026-0002', $second->number);
        $this->assertCount(3, $first->lines);
    }

    public function test_unbalanced_one_sided_and_unknown_lines_are_refused(): void
    {
        [$company, $poster] = $this->setUpCompany();

        $cases = [
            'unbalanced' => [['account' => '11110', 'debit' => '100'], ['account' => '40310', 'credit' => '99.99']],
            'both sides' => [['account' => '11110', 'debit' => '100', 'credit' => '100'], ['account' => '40310', 'credit' => '0']],
            'neither side' => [['account' => '11110', 'debit' => '0'], ['account' => '40310', 'credit' => '0']],
            'unknown account' => [['account' => '99999', 'debit' => '100'], ['account' => '40310', 'credit' => '100']],
            'one line' => [['account' => '11110', 'debit' => '100']],
            'negative' => [['account' => '11110', 'debit' => '-100'], ['account' => '40310', 'credit' => '-100']],
            'fraction of a centavo' => [['account' => '11110', 'debit' => '100.005'], ['account' => '40310', 'credit' => '100.005']],
        ];
        foreach ($cases as $name => $lines) {
            try {
                $poster->post($company, $this->draft($lines));
                $this->fail("{$name} should have been refused");
            } catch (JournalException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_an_inactive_account_cannot_be_posted_to(): void
    {
        [$company, $poster] = $this->setUpCompany();
        Account::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => '11110'])->update(['is_active' => false]);

        $this->expectException(JournalException::class);
        $poster->post($company, $this->draft());
    }

    public function test_the_period_rules_apply(): void
    {
        [$company, $poster] = $this->setUpCompany();
        FiscalPeriod::where(['company_id' => $company->id, 'year' => 2026, 'number' => 3])->update(['status' => 'locked']);

        $this->expectException(PeriodLockedException::class);
        $poster->post($company, $this->draft());
    }

    public function test_the_same_idempotency_key_posts_once(): void
    {
        [$company, $poster] = $this->setUpCompany();

        $a = $poster->post($company, $this->draft(key: 'doc:1'));
        $b = $poster->post($company, $this->draft(key: 'doc:1'));

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_posted_entries_and_lines_cannot_be_edited_or_deleted(): void
    {
        [$company, $poster] = $this->setUpCompany();
        $entry = $poster->post($company, $this->draft());

        foreach ([fn () => $entry->update(['memo' => 'changed']), fn () => $entry->delete(), fn () => $entry->lines->first()->update(['debit' => 1]), fn () => $entry->lines->first()->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('A posted journal was changed.');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_reversal_mirrors_the_entry_links_both_and_zeroes_the_balances(): void
    {
        [$company, $poster] = $this->setUpCompany();
        $entry = $poster->post($company, $this->draft());

        $reversal = $poster->reverse($entry, CarbonImmutable::parse('2026-03-12'));

        $this->assertSame($entry->id, $reversal->reverses_id);
        $this->assertSame($reversal->id, $entry->fresh()->reversed_by_id);
        $this->assertSame('1120.00', (string) $reversal->lines->firstWhere('account.code', '11110')->credit);
        $this->assertSame('0.00', app(LedgerReport::class)->balance($company, '11110'));
        $trial = app(LedgerReport::class)->trialBalance($company, CarbonImmutable::parse('2026-12-31'));
        $this->assertSame($trial['debit'], $trial['credit']);
    }

    public function test_an_entry_is_reversed_once_and_a_reversal_cannot_be_reversed(): void
    {
        [$company, $poster] = $this->setUpCompany();
        $entry = $poster->post($company, $this->draft());
        $reversal = $poster->reverse($entry, CarbonImmutable::parse('2026-03-12'));

        foreach ([$entry->fresh(), $reversal] as $target) {
            try {
                $poster->reverse($target, CarbonImmutable::parse('2026-03-13'));
                $this->fail('Second reversal accepted.');
            } catch (JournalException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_a_locked_period_is_corrected_by_reversing_in_an_open_period(): void
    {
        [$company, $poster] = $this->setUpCompany();
        $entry = $poster->post($company, $this->draft(date: '2026-03-10'));
        FiscalPeriod::where(['company_id' => $company->id, 'year' => 2026, 'number' => 3])->update(['status' => 'locked']);

        try {
            $poster->reverse($entry, CarbonImmutable::parse('2026-03-20'));
            $this->fail('Reversal inside a locked period accepted.');
        } catch (PeriodLockedException) {
        }
        $reversal = $poster->reverse($entry, CarbonImmutable::parse('2026-04-02'));

        $this->assertSame('2026-04-02', $reversal->entry_date->toDateString());
    }

    public function test_account_ledger_runs_a_balance_on_the_normal_side(): void
    {
        [$company, $poster] = $this->setUpCompany();
        $poster->post($company, $this->draft(date: '2026-02-01')); // cash +1120
        $poster->post($company, new JournalDraft(CarbonImmutable::parse('2026-03-05'), 'Paid rent', [['account' => '72210', 'debit' => '300'], ['account' => '11110', 'credit' => '300']]));
        $account = Account::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => '11110'])->firstOrFail();

        $all = app(LedgerReport::class)->accountLedger($company, $account, null, null);
        $this->assertSame(['1120.00', '820.00'], array_column($all['rows'], 'balance'));

        $from = app(LedgerReport::class)->accountLedger($company, $account, CarbonImmutable::parse('2026-03-01'), null);
        $this->assertSame('1120.00', $from['opening']);
        $this->assertSame('820.00', $from['closing']);
        $this->assertCount(1, $from['rows']);
    }

    public function test_trial_balance_debits_equal_credits_across_many_entries(): void
    {
        [$company, $poster] = $this->setUpCompany();
        foreach (['10.10', '20.20', '33.33', '0.07'] as $amount) {
            $poster->post($company, new JournalDraft(CarbonImmutable::parse('2026-03-05'), 'x', [['account' => '11110', 'debit' => $amount], ['account' => '40310', 'credit' => $amount]]));
        }
        $trial = app(LedgerReport::class)->trialBalance($company, CarbonImmutable::parse('2026-12-31'));

        $this->assertSame('63.70', $trial['debit']);
        $this->assertSame('63.70', $trial['credit']);
        $this->assertSame(8, JournalLine::withoutGlobalScopes()->count());
    }
}
