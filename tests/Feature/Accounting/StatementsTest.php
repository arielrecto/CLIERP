<?php

namespace Tests\Feature\Accounting;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class StatementsTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function journal($admin, string $date, array $lines): void
    {
        $this->actingAs($admin)->post('/accounting/journals', ['date' => $date, 'memo' => 'Test', 'lines' => $lines])->assertSessionHasNoErrors();
    }

    public function test_profit_balance_sheet_and_cash_flow_tie_to_the_ledger(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');
        $admin = $this->userWithRole($company);
        $this->journal($admin, '2026-01-02', [['account' => '11130', 'debit' => '50000'], ['account' => '30400', 'credit' => '50000']]); // opening cash
        $this->journal($admin, '2026-02-10', [['account' => '11250', 'debit' => '11200'], ['account' => '40310', 'credit' => '10000'], ['account' => '21350', 'credit' => '1200']]); // credit sale
        $this->journal($admin, '2026-02-12', [['account' => '51000', 'debit' => '6000'], ['account' => '11510', 'credit' => '6000']]); // cost of goods
        $this->journal($admin, '2026-02-15', [['account' => '11510', 'debit' => '8000'], ['account' => '21210', 'credit' => '8000']]); // stock bought on credit
        $this->journal($admin, '2026-02-20', [['account' => '11110', 'debit' => '4000'], ['account' => '11250', 'credit' => '4000']]); // collected

        $this->actingAs($admin)->get('/accounting/statements?tab=profit-loss&from=2026-01-01&to=2026-03-31')->assertInertia(fn (Assert $p) => $p
            ->where('profitLoss.totals.revenue', '10000.00')->where('profitLoss.totals.cost', '6000.00')->where('profitLoss.totals.gross', '4000.00')->where('profitLoss.totals.net', '4000.00'));

        $this->actingAs($admin)->get('/accounting/statements?tab=balance-sheet&to=2026-03-31')->assertInertia(fn (Assert $p) => $p
            ->where('balanceSheet.totals.balanced', true)->where('balanceSheet.totals.earnings', '4000.00')->where('balanceSheet.totals.assets', '63200.00'));

        // Cash moved from 50,000 to 54,000: profit 4,000, less receivable up 7,200, less inventory up 2,000, plus VAT 1,200 and payables 8,000.
        $this->actingAs($admin)->get('/accounting/statements?tab=cash-flow&from=2026-02-01&to=2026-03-31')->assertInertia(fn (Assert $p) => $p
            ->where('cashFlow.totals.agrees', true)->where('cashFlow.totals.change', '4000.00')->where('cashFlow.totals.cash_change', '4000.00'));
        $this->actingAs($admin)->get('/accounting/statements?tab=cash-flow&from=2026-01-01&to=2026-03-31')->assertInertia(fn (Assert $p) => $p
            ->where('cashFlow.totals.agrees', true)->where('cashFlow.totals.change', '54000.00')->where('cashFlow.totals.financing', '50000.00'));

        $viewer = $this->userWithPermissions($company, ['accounting.ledger.view']);
        $this->actingAs($viewer)->get('/accounting/statements')->assertForbidden();
    }
}
