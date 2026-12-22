<?php

namespace Tests\Feature\Inventory;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Services\InventoryReconciliation;
use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Services\PostingException;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

/** Inventory alone keeps a stock ledger; with Accounting on, its own movements also reach the general ledger. */
class InventoryJournalLinkTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function stock(bool $withAccounting): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, ...($withAccounting ? ['products', 'inventory', 'accounting'] : ['products', 'inventory']));

        return [$company, $this->makeProduct($company), $this->mainWarehouse($company), CarbonImmutable::parse('2026-03-10')];
    }

    public function test_without_accounting_stock_moves_and_nothing_is_posted(): void
    {
        [$company, $product, $wh, $d] = $this->stock(false);

        app(StockLedger::class)->opening($company, $product, $wh, '10', '25', $d);
        app(StockLedger::class)->adjust($company, $product, $wh, '-1', 'damage', $d);

        $this->assertSame(2, StockMovement::withoutGlobalScopes()->count());
        $this->assertSame(0, JournalEntry::withoutGlobalScopes()->count());
        $this->assertNull(app(InventoryReconciliation::class)->check($company));
    }

    public function test_opening_and_adjustments_post_balanced_journals_that_reconcile(): void
    {
        [$company, $product, $wh, $d] = $this->stock(true);
        $ledger = app(StockLedger::class);

        $ledger->opening($company, $product, $wh, '10', '25', $d); // +250
        $ledger->adjust($company, $product, $wh, '-2', 'spoilage', $d); // −50 to inventory loss
        $ledger->adjust($company, $product, $wh, '1', 'found', $d); // +25

        $entries = JournalEntry::withoutGlobalScopes()->orderBy('id')->get();
        $this->assertCount(3, $entries);
        $loss = $entries[1]->lines->mapWithKeys(fn ($l) => [$l->account->code => [(string) $l->debit, (string) $l->credit]]);
        $this->assertSame(['50.00', '0.00'], $loss['51200']);
        $this->assertSame(['0.00', '50.00'], $loss['11510']);

        $check = app(InventoryReconciliation::class)->check($company);
        $this->assertSame(['225.00', '225.00', '0.00'], [$check['stock'], $check['gl'], $check['difference']]);
    }

    public function test_receipts_post_but_issues_and_transfers_are_left_alone(): void
    {
        [$company, $product, $wh, $d] = $this->stock(true);
        $ledger = app(StockLedger::class);

        $ledger->receive($company, $product, $wh, '10', '10', $d, 'GR-1');
        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count(), 'goods received are accrued at once');
        $ledger->issue($company, $product, $wh, '2', $d, 'DR-1');
        $ledger->transfer($company, $product, $wh, $this->makeWarehouse($company), '3', $d);

        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count());
        $check = app(InventoryReconciliation::class)->check($company);
        $this->assertSame('-20.00', $check['difference'], 'the issue reduces stock; Sales posts its cost of goods sold later');
    }

    public function test_a_movement_is_rolled_back_when_its_journal_cannot_post(): void
    {
        [$company, $product, $wh, $d] = $this->stock(true);
        Account::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => '30400'])->delete();

        try {
            app(StockLedger::class)->opening($company, $product, $wh, '10', '25', $d);
            $this->fail('Opening stock posted without its offset account.');
        } catch (PostingException) {
        }

        $this->assertSame(0, StockMovement::withoutGlobalScopes()->count());
        $this->assertSame(0, StockBalance::withoutGlobalScopes()->count());
        $this->assertSame(0, JournalLine::withoutGlobalScopes()->count());
    }

    public function test_a_locked_period_blocks_both_ledgers_together(): void
    {
        [$company, $product, $wh, $d] = $this->stock(true);
        FiscalPeriod::where(['company_id' => $company->id, 'year' => 2026, 'number' => 3])->update(['status' => 'locked']);

        $this->expectException(PeriodLockedException::class);
        app(StockLedger::class)->opening($company, $product, $wh, '10', '25', $d);
    }
}
