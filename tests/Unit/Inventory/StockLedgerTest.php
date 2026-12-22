<?php

namespace Tests\Unit\Inventory;

use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockException;
use App\Modules\Inventory\Services\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function setUpStock(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'products', 'inventory');

        return [$company, $this->makeProduct($company), $this->mainWarehouse($company), app(StockLedger::class), CarbonImmutable::parse('2026-03-10')];
    }

    public function test_receipts_build_a_weighted_average_cost(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();

        $ledger->receive($company, $product, $wh, '10', '100', $d, 'GR-1');
        $second = $ledger->receive($company, $product, $wh, '10', '120', $d, 'GR-2');

        $this->assertSame('20.0000', $second->balance_quantity);
        $this->assertSame('2200.00', $second->balance_value);
        $issue = $ledger->issue($company, $product, $wh, '4', $d, 'DR-1');
        $this->assertSame('110.0000', $issue->unit_cost);
        $this->assertSame('-440.00', $issue->value);
        $this->assertSame('16.0000', $issue->balance_quantity);
        $this->assertSame('1760.00', $issue->balance_value);
    }

    public function test_issuing_everything_leaves_no_value_residue(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $ledger->receive($company, $product, $wh, '3', '33.33', $d, 'GR-1'); // 99.99 in total
        $ledger->issue($company, $product, $wh, '1', $d, 'DR-1');
        $last = $ledger->issue($company, $product, $wh, '2', $d, 'DR-2');

        $this->assertSame('0.0000', $last->balance_quantity);
        $this->assertSame('0.00', $last->balance_value);
    }

    public function test_stock_cannot_go_negative(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $ledger->receive($company, $product, $wh, '5', '10', $d, 'GR-1');

        $this->expectException(StockException::class);
        $this->expectExceptionMessage('Not enough stock');
        try {
            $ledger->issue($company, $product, $wh, '5.0001', $d, 'DR-1');
        } finally {
            $this->assertSame('5.0000', StockBalance::withoutGlobalScopes()->firstOrFail()->quantity);
            $this->assertSame(1, StockMovement::withoutGlobalScopes()->count());
        }
    }

    public function test_a_transfer_moves_value_at_cost_and_links_both_legs(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $annex = $this->makeWarehouse($company);
        $ledger->receive($company, $product, $wh, '3', '33.33', $d, 'GR-1');

        $moves = $ledger->transfer($company, $product, $wh, $annex, '2', $d);

        $this->assertSame('TR-2026-0001', $moves['out']->reference);
        $this->assertSame($moves['out']->transfer_group, $moves['in']->transfer_group);
        $this->assertSame('-66.66', $moves['out']->value);
        $this->assertSame('66.66', $moves['in']->value);
        $this->assertSame('33.33', (string) StockBalance::withoutGlobalScopes()->where('warehouse_id', $wh->id)->value('value'));
        $this->assertSame('99.99', number_format((float) StockBalance::withoutGlobalScopes()->sum('value'), 2, '.', ''), 'transfers never change the total value');
    }

    public function test_a_transfer_that_cannot_be_covered_writes_nothing(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $annex = $this->makeWarehouse($company);
        $ledger->receive($company, $product, $wh, '1', '10', $d, 'GR-1');

        try {
            $ledger->transfer($company, $product, $wh, $annex, '2', $d);
            $this->fail('Transfer of missing stock accepted.');
        } catch (StockException) {
        }
        $this->assertSame(1, StockMovement::withoutGlobalScopes()->count());
        $this->expectException(StockException::class);
        $ledger->transfer($company, $product, $wh, $wh, '1', $d);
    }

    public function test_adjustments_need_a_reason_and_are_valued_at_average_cost(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $ledger->receive($company, $product, $wh, '10', '50', $d, 'GR-1');

        $loss = $ledger->adjust($company, $product, $wh, '-2', 'damage', $d);
        $this->assertSame('ADJ-2026-0001', $loss->reference);
        $this->assertSame('-100.00', $loss->value);
        $gain = $ledger->adjust($company, $product, $wh, '1', 'found', $d);
        $this->assertSame('50.0000', $gain->unit_cost);

        $this->expectException(StockException::class);
        $ledger->adjust($company, $product, $wh, '1', 'because', $d);
    }

    public function test_stock_coming_into_an_empty_item_needs_a_cost(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();

        $this->expectException(StockException::class);
        $ledger->adjust($company, $product, $wh, '1', 'found', $d);
    }

    public function test_only_active_stocked_items_in_the_same_company_move(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $service = $this->makeProduct($company, 'SVC-1', ['type' => 'service', 'is_stocked' => false]);
        $other = $this->makeCompany('Other');
        $this->enableModules($other, 'products', 'inventory');

        foreach ([
            fn () => $ledger->receive($company, $service, $wh, '1', '10', $d, 'GR'),
            fn () => $ledger->receive($company, $product, $this->mainWarehouse($other), '1', '10', $d, 'GR'),
            fn () => $ledger->receive($company, $product, $wh, '0', '10', $d, 'GR'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Invalid movement accepted.');
            } catch (StockException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, StockMovement::withoutGlobalScopes()->count());
    }

    public function test_locked_periods_refuse_movements(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        FiscalPeriod::where(['company_id' => $company->id, 'year' => 2026, 'number' => 3])->update(['status' => 'locked']);

        $this->expectException(PeriodLockedException::class);
        $ledger->receive($company, $product, $wh, '1', '10', $d, 'GR');
    }

    public function test_the_same_key_records_a_movement_once(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();

        $a = $ledger->receive($company, $product, $wh, '5', '10', $d, 'GR-1', key: 'gr:1');
        $b = $ledger->receive($company, $product, $wh, '5', '10', $d, 'GR-1', key: 'gr:1');

        $this->assertSame($a->id, $b->id);
        $this->assertSame('5.0000', StockBalance::withoutGlobalScopes()->firstOrFail()->quantity);
    }

    public function test_ledger_rows_are_immutable_and_balances_equal_the_ledger(): void
    {
        [$company, $product, $wh, $ledger, $d] = $this->setUpStock();
        $row = $ledger->receive($company, $product, $wh, '7', '12.50', $d, 'GR-1');
        $ledger->issue($company, $product, $wh, '3', $d, 'DR-1');

        foreach ([fn () => $row->update(['quantity' => 1]), fn () => $row->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Ledger row changed.');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->assertEquals(StockMovement::withoutGlobalScopes()->sum('quantity'), StockBalance::withoutGlobalScopes()->sum('quantity'));
        $this->assertEquals(StockMovement::withoutGlobalScopes()->sum('value'), StockBalance::withoutGlobalScopes()->sum('value'));
    }
}
