<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankReconciliation;
use App\Modules\Accounting\Models\JournalLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class BankReconciliationTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function journal($admin, string $date, string $debit, string $credit, string $amount): void
    {
        $this->actingAs($admin)->post('/accounting/journals', ['date' => $date, 'memo' => "Move {$amount}", 'lines' => [
            ['account' => $debit, 'debit' => $amount], ['account' => $credit, 'credit' => $amount],
        ]])->assertSessionHasNoErrors();
    }

    public function test_only_matching_statements_can_be_finished_and_cleared_lines_do_not_come_back(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');
        $admin = $this->userWithRole($company);
        $bank = Account::withoutGlobalScopes()->where('code', '11130')->firstOrFail();
        $this->journal($admin, '2026-03-02', '11130', '30400', '10000.00'); // opening deposit
        $this->journal($admin, '2026-03-10', '11130', '11250', '2500.00');
        $this->journal($admin, '2026-03-12', '21210', '11130', '4000.00'); // check issued, not yet cashed
        $ids = JournalLine::withoutGlobalScopes()->where('account_id', $bank->id)->orderBy('id')->pluck('id')->all();
        $this->assertCount(3, $ids);

        $this->actingAs($admin)->get('/accounting/bank-reconciliation?account=11130&as_of=2026-03-31')->assertInertia(fn (Assert $p) => $p->component('accounting/BankReconciliation')
            ->where('position.book', '8500.00')->where('position.cleared', '0.00')->has('position.lines', 3));

        $finish = fn (array $lines, string $balance, string $date = '2026-03-31') => $this->actingAs($admin)->post('/accounting/bank-reconciliation', ['account_id' => $bank->id, 'statement_date' => $date, 'statement_balance' => $balance, 'lines' => $lines]);
        $finish([$ids[0], $ids[1]], '12000.00')->assertSessionHasErrors('statement_balance'); // off by 500
        $this->assertSame(0, BankReconciliation::withoutGlobalScopes()->count());
        $finish([$ids[0], $ids[1], $ids[2]], '8500.00', '2026-03-11')->assertSessionHasErrors('statement_balance'); // 03-12 line is after the statement date
        $finish([], '0')->assertSessionHasErrors('statement_balance'); // nothing ticked

        $finish([$ids[0], $ids[1]], '12500.00')->assertSessionHasNoErrors();
        $rec = BankReconciliation::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(2, $rec->cleared_count);

        // The outstanding check is all that is left, and the two cleared lines cannot be cleared again.
        $this->actingAs($admin)->get('/accounting/bank-reconciliation?account=11130&as_of=2026-04-30')->assertInertia(fn (Assert $p) => $p
            ->where('position.cleared', '12500.00')->has('position.lines', 1)->where('position.lines.0.id', $ids[2])->where('position.last', '2026-03-31'));
        $finish([$ids[0]], '12500.00', '2026-04-30')->assertSessionHasErrors('statement_balance');
        $finish([$ids[2]], '8500.00', '2026-04-30')->assertSessionHasNoErrors(); // the check cashed
        $this->assertSame(2, BankReconciliation::withoutGlobalScopes()->count());
    }

    public function test_it_only_offers_bank_accounts_and_respects_permission(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');
        $admin = $this->userWithRole($company);
        $cash = Account::withoutGlobalScopes()->where('code', '11110')->firstOrFail();
        $this->actingAs($admin)->post('/accounting/bank-reconciliation', ['account_id' => $cash->id, 'statement_date' => '2026-03-31', 'statement_balance' => '0'])->assertNotFound();
        $this->actingAs($admin)->get('/accounting/bank-reconciliation')->assertInertia(fn (Assert $p) => $p->has('banks', 1)->where('banks.0.code', '11130'));

        $viewer = $this->userWithPermissions($company, ['accounting.ledger.view']);
        $this->actingAs($viewer)->get('/accounting/bank-reconciliation')->assertForbidden();
    }
}
