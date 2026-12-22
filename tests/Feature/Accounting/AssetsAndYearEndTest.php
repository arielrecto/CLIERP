<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\FiscalPeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class AssetsAndYearEndTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');

        return [$company, $this->userWithRole($company)];
    }

    private function register($admin, array $extra = []): void
    {
        $category = AssetCategory::withoutGlobalScopes()->where('name', 'Furniture, fixtures and equipment')->firstOrFail();
        $this->actingAs($admin)->post('/accounting/assets', $extra + ['name' => 'Delivery shelving', 'asset_category_id' => $category->id, 'purchase_date' => '2026-01-15', 'cost' => '60000', 'salvage_value' => '6000', 'life_months' => 36, 'credit_account' => '11130'])->assertSessionHasNoErrors();
    }

    public function test_straight_line_depreciation_starts_in_the_purchase_month_and_stops_at_salvage(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2026-01-02', 'memo' => 'Open', 'lines' => [['account' => '11130', 'debit' => '100000'], ['account' => '30400', 'credit' => '100000']]])->assertSessionHasNoErrors();
        $this->register($admin);
        $asset = FixedAsset::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('FA-2026-0001', $asset->number);
        $this->assertNotNull($asset->acquisition_journal);
        $ledger = app(LedgerReport::class);
        $this->assertSame('60000.00', $ledger->balance($company, '14180'));

        // (60,000 − 6,000) ÷ 36 = 1,500 a month: January through March = 3 runs, in one go.
        $run = fn (string $to) => $this->actingAs($admin)->post('/accounting/assets/depreciate', ['through' => $to]);
        $run('2026-03-31')->assertSessionHasNoErrors();
        $this->assertSame('4500.00', (string) $asset->fresh()->accumulated);
        $this->assertSame('4500.00', $ledger->balance($company, '14181'));
        $this->assertSame('4500.00', $ledger->balance($company, '72530'));
        $this->assertSame('55500.00', $asset->fresh()->bookValue());
        $run('2026-03-31')->assertSessionHasNoErrors(); // repeat does nothing
        $this->assertSame('4500.00', (string) $asset->fresh()->accumulated);

        $run('2027-01-31')->assertSessionHasErrors('through'); // no fiscal period yet
        foreach ([2027, 2028, 2029] as $year) {
            app(FiscalPeriodService::class)->generateYear($company, $year);
        }
        $run('2029-12-31')->assertSessionHasNoErrors();
        $asset->refresh();
        $this->assertSame('54000.00', (string) $asset->accumulated, 'stops at cost less salvage');
        $this->assertSame('6000.00', $asset->bookValue());
        $this->assertSame(FixedAsset::FULLY_DEPRECIATED, $asset->status);
        $this->assertSame(36, $asset->depreciations()->count());
    }

    public function test_land_is_not_depreciated_and_rules_are_enforced(): void
    {
        [, $admin] = $this->setUpCompany();
        $land = AssetCategory::withoutGlobalScopes()->where('name', 'Land')->firstOrFail();
        $this->actingAs($admin)->post('/accounting/assets', ['name' => 'Lot 4', 'asset_category_id' => $land->id, 'purchase_date' => '2026-02-01', 'cost' => '500000', 'life_months' => 12])->assertSessionHasNoErrors();
        $this->assertNull(FixedAsset::withoutGlobalScopes()->value('life_months'));
        $this->actingAs($admin)->post('/accounting/assets/depreciate', ['through' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', (string) FixedAsset::withoutGlobalScopes()->value('accumulated'));

        $ffe = AssetCategory::withoutGlobalScopes()->where('name', 'Furniture, fixtures and equipment')->firstOrFail();
        $base = ['name' => 'Desk', 'asset_category_id' => $ffe->id, 'purchase_date' => '2026-02-01'];
        $this->actingAs($admin)->post('/accounting/assets', $base + ['cost' => '1000', 'salvage_value' => '2000'])->assertSessionHasErrors('cost');
        $this->actingAs($admin)->post('/accounting/assets', $base + ['cost' => '0'])->assertSessionHasErrors('cost');
        $this->actingAs($admin)->post('/accounting/assets/categories', ['name' => 'Bad', 'asset_account' => '99999', 'depreciable' => false])->assertSessionHasErrors('asset_account');
        $this->actingAs($admin)->post('/accounting/assets/categories', ['name' => 'Nursery', 'asset_account' => '14290', 'depreciable' => false])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/accounting/assets')->assertInertia(fn (Assert $p) => $p->has('assets', 1)->has('categories', 6));
        $viewer = $this->userWithPermissions(Company::first(), ['accounting.ledger.view']);
        $this->actingAs($viewer)->get('/accounting/assets')->assertForbidden();
    }

    public function test_the_closing_entry_zeroes_income_accounts_once_and_keeps_the_statements_right(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $post = fn (string $date, array $lines) => $this->actingAs($admin)->post('/accounting/journals', ['date' => $date, 'memo' => 'T', 'lines' => $lines])->assertSessionHasNoErrors();
        $post('2026-01-02', [['account' => '11130', 'debit' => '50000'], ['account' => '30400', 'credit' => '50000']]);
        $post('2026-03-10', [['account' => '11110', 'debit' => '10000'], ['account' => '40310', 'credit' => '10000']]);
        $post('2026-03-12', [['account' => '51000', 'debit' => '6000'], ['account' => '11110', 'credit' => '6000']]);
        $post('2026-04-01', [['account' => '73370', 'debit' => '500'], ['account' => '11110', 'credit' => '500']]);

        $this->actingAs($admin)->get('/accounting/year-end?year=2026')->assertInertia(fn (Assert $p) => $p->where('checklist.net', '3500.00')->where('checklist.closed', false)->where('checklist.ready', true));
        $this->actingAs($admin)->post('/accounting/year-end', ['year' => 2026])->assertSessionHasNoErrors();
        $ledger = app(LedgerReport::class);
        $this->assertSame('0.00', $ledger->balance($company, '40310'));
        $this->assertSame('0.00', $ledger->balance($company, '51000'));
        $this->assertSame('53500.00', $ledger->balance($company, '30400'));

        $this->actingAs($admin)->post('/accounting/year-end', ['year' => 2026])->assertSessionHasErrors('year'); // once only
        $this->actingAs($admin)->get('/accounting/year-end?year=2026')->assertInertia(fn (Assert $p) => $p->where('checklist.closed', true)->where('checklist.net', '3500.00'));
        $this->actingAs($admin)->post('/accounting/year-end', ['year' => 2025])->assertSessionHasErrors('year'); // nothing to close

        // The year's profit and loss still reads in full, and the balance sheet still balances.
        $this->actingAs($admin)->get('/accounting/statements?tab=profit-loss&from=2026-01-01&to=2026-12-31')->assertInertia(fn (Assert $p) => $p->where('profitLoss.totals.net', '3500.00'));
        $this->actingAs($admin)->get('/accounting/statements?tab=balance-sheet&to=2026-12-31')->assertInertia(fn (Assert $p) => $p->where('balanceSheet.totals.balanced', true)->where('balanceSheet.totals.earnings', '0.00'));
        $this->actingAs($admin)->get('/accounting/statements?tab=cash-flow&from=2026-01-01&to=2026-12-31')->assertInertia(fn (Assert $p) => $p->where('cashFlow.totals.agrees', true));
        $this->assertNotNull(Account::withoutGlobalScopes()->where('code', '30400')->first());
        $this->assertTrue(CarbonImmutable::parse('2026-12-31')->isLastOfMonth());
    }
}
