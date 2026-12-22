<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class JournalPagesTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'accounting');

        return [$company, $this->userWithRole($company)];
    }

    private function lines(string $amount = '500'): array
    {
        return [['account' => '11110', 'debit' => $amount], ['account' => '40310', 'credit' => $amount]];
    }

    public function test_an_accountant_posts_lists_and_reverses_a_journal(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2026-03-10', 'memo' => 'Cash sale', 'lines' => $this->lines()])->assertSessionHasNoErrors();
        $entry = JournalEntry::firstOrFail();

        $this->actingAs($admin)->get('/accounting/journals')->assertInertia(fn (Assert $p) => $p
            ->component('accounting/Journals')->has('entries.data', 1)->where('entries.data.0.number', 'JV-2026-0001')->where('entries.data.0.total', '500.00')->has('entries.data.0.lines', 2));

        $this->actingAs($admin)->post("/accounting/journals/{$entry->id}/reverse", ['date' => '2026-03-11'])->assertSessionHasNoErrors();
        $this->assertNotNull($entry->fresh()->reversed_by_id);
        $this->actingAs($admin)->post("/accounting/journals/{$entry->id}/reverse", ['date' => '2026-03-12'])->assertSessionHasErrors('date');
    }

    public function test_rule_breaks_come_back_as_form_errors(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2026-03-10', 'memo' => 'Bad', 'lines' => [['account' => '11110', 'debit' => '5'], ['account' => '40310', 'credit' => '4']]])->assertSessionHasErrors('lines');
        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2020-01-10', 'memo' => 'Old', 'lines' => $this->lines()])->assertSessionHasErrors('lines'); // no period
        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2026-03-10', 'lines' => $this->lines()])->assertSessionHasErrors('memo');
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_the_ledger_and_trial_balance_pages_show_posted_figures(): void
    {
        [, $admin] = $this->setUpCompany();
        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2026-03-10', 'memo' => 'Cash sale', 'lines' => $this->lines('750.50')]);

        $this->actingAs($admin)->get('/accounting/ledger?account=11110')->assertInertia(fn (Assert $p) => $p
            ->component('accounting/AccountLedger')->where('account.code', '11110')->where('ledger.closing', '750.50')->has('ledger.rows', 1));
        $this->actingAs($admin)->get('/accounting/trial-balance?as_of=2026-12-31')->assertInertia(fn (Assert $p) => $p
            ->component('accounting/TrialBalance')->where('trial.debit', '750.50')->where('trial.credit', '750.50')->where('reconciliation', null));
    }

    public function test_journals_are_private_to_their_company(): void
    {
        [, $adminA] = $this->setUpCompany('A');
        [$b, $adminB] = $this->setUpCompany('B');
        $this->actingAs($adminB)->post('/accounting/journals', ['date' => '2026-03-10', 'memo' => 'B only', 'lines' => $this->lines()]);
        $theirs = JournalEntry::withoutGlobalScopes()->where('company_id', $b->id)->firstOrFail();

        $this->actingAs($adminA)->get('/accounting/journals')->assertInertia(fn (Assert $p) => $p->has('entries.data', 0));
        $this->actingAs($adminA)->post("/accounting/journals/{$theirs->id}/reverse", ['date' => '2026-03-11'])->assertNotFound();
        $this->assertNull($theirs->fresh()->reversed_by_id);
    }

    public function test_posting_and_reversing_need_their_own_permissions(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');
        $viewer = $this->userWithPermissions($company, ['accounting.journals.view', 'accounting.ledger.view']);
        $poster = $this->userWithPermissions($company, ['accounting.journals.view', 'accounting.journals.post']);

        $this->actingAs($viewer)->get('/accounting/journals')->assertOk();
        $this->actingAs($viewer)->post('/accounting/journals', ['date' => '2026-03-10', 'memo' => 'x', 'lines' => $this->lines()])->assertForbidden();
        $this->actingAs($poster)->post('/accounting/journals', ['date' => '2026-03-10', 'memo' => 'x', 'lines' => $this->lines()])->assertSessionHasNoErrors();
        $this->actingAs($poster)->post('/accounting/journals/'.JournalEntry::firstOrFail()->id.'/reverse', ['date' => '2026-03-11'])->assertForbidden();
        $this->actingAs($poster)->get('/accounting/ledger')->assertForbidden();
    }

    public function test_the_pages_are_not_found_when_accounting_is_off(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->get('/accounting/journals')->assertNotFound();
        $this->actingAs($admin)->get('/accounting/trial-balance')->assertNotFound();
    }
}
