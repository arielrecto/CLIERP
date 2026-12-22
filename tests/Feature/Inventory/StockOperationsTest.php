<?php

namespace Tests\Feature\Inventory;

use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class StockOperationsTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function stocked(string ...$extra): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'products', 'inventory', ...$extra);
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company);
        $main = $this->mainWarehouse($company);
        app(StockLedger::class)->opening($company, $product, $main, '100', '10', CarbonImmutable::parse('2026-03-01'));

        return [$company, $admin, $product, $main];
    }

    public function test_reorder_levels_flag_what_to_order_and_estimate_days_of_cover(): void
    {
        [$company, $admin, $product, $main] = $this->stocked();
        app(StockLedger::class)->issue($company, $product, $main, '70', CarbonImmutable::now(), 'SALE-1'); // 30 left, 70 sold in 30 days

        $this->actingAs($admin)->post('/inventory/replenishment', ['product_id' => $product->id, 'warehouse_id' => $main->id, 'min_level' => 40, 'max_level' => 200])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/inventory/replenishment')->assertInertia(fn (Assert $p) => $p->component('inventory/Replenishment')
            ->where('kpis.order_now', 1)->where('rows.0.status', 'order_now')->where('rows.0.suggested', '170.0000')->where('rows.0.cover_days', 12)->where('canSource', false));

        // Saving again updates rather than duplicating; healthy stock suggests nothing.
        $this->actingAs($admin)->post('/inventory/replenishment', ['product_id' => $product->id, 'warehouse_id' => $main->id, 'min_level' => 10, 'max_level' => 50])->assertSessionHasNoErrors();
        $this->assertSame(1, StockLevel::count());
        $this->actingAs($admin)->get('/inventory/replenishment')->assertInertia(fn (Assert $p) => $p->where('rows.0.status', 'healthy')->where('rows.0.suggested', '0.0000'));
    }

    public function test_reorder_levels_are_validated(): void
    {
        [, $admin, $product, $main] = $this->stocked();

        $this->actingAs($admin)->post('/inventory/replenishment', ['product_id' => $product->id, 'warehouse_id' => $main->id, 'min_level' => 50, 'max_level' => 10])->assertSessionHasErrors('max_level');
        $this->actingAs($admin)->post('/inventory/replenishment', ['product_id' => 999, 'warehouse_id' => $main->id, 'min_level' => 1, 'max_level' => 10])->assertSessionHasErrors('product_id');
        $this->assertSame(0, StockLevel::count());
    }

    public function test_a_count_posts_only_what_changed_since_the_sheet_was_made(): void
    {
        [$company, $admin, $product, $main] = $this->stocked('accounting');

        $this->actingAs($admin)->post('/inventory/counts', ['warehouse_id' => $main->id, 'count_date' => '2026-03-20'])->assertSessionHasNoErrors();
        $count = StockCount::with('lines')->firstOrFail();
        $line = $count->lines->first();
        $this->assertSame(['PC-2026-0001', '100.0000'], [$count->number, (string) $line->system_quantity]);

        $this->actingAs($admin)->post("/inventory/counts/{$count->id}/post")->assertSessionHasErrors('counted'); // nothing counted yet
        $this->actingAs($admin)->put("/inventory/counts/{$count->id}", ['counted' => [$line->id => 90]])->assertSessionHasNoErrors();

        // 5 were sold while counting: the books say 95, the shelf says 90, so only 5 are missing.
        app(StockLedger::class)->issue($company, $product, $main, '5', CarbonImmutable::parse('2026-03-20'), 'SALE-2');
        $this->actingAs($admin)->post("/inventory/counts/{$count->id}/post")->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame(['-5.0000', '-50.00', 'posted'], [(string) $line->variance_quantity, (string) $line->variance_value, $count->fresh()->status]);
        $this->assertSame('90.0000', (string) StockBalance::withoutGlobalScopes()->firstOrFail()->quantity);
        $movement = StockMovement::withoutGlobalScopes()->where('type', 'adjustment')->firstOrFail();
        $this->assertSame(['count_variance', 'Count PC-2026-0001'], [$movement->reason, $movement->note]);
        $this->assertSame('50.00', app(LedgerReport::class)->balance($company, '51200'), 'the shortage is an inventory loss in the GL');

        $this->actingAs($admin)->put("/inventory/counts/{$count->id}", ['counted' => [$line->id => 1]])->assertSessionHasErrors('counted'); // posted counts are final
        $this->actingAs($admin)->post("/inventory/counts/{$count->id}/post")->assertSessionHasErrors('counted');
    }

    public function test_a_count_needs_stock_and_a_valid_quantity(): void
    {
        [$company, $admin, , $main] = $this->stocked();
        $empty = $this->makeWarehouse($company);

        $this->actingAs($admin)->post('/inventory/counts', ['warehouse_id' => $empty->id, 'count_date' => '2026-03-20'])->assertSessionHasErrors('warehouse_id');
        $this->actingAs($admin)->post('/inventory/counts', ['warehouse_id' => 9999, 'count_date' => '2026-03-20'])->assertSessionHasErrors('warehouse_id');

        $this->actingAs($admin)->post('/inventory/counts', ['warehouse_id' => $main->id, 'count_date' => '2026-03-20']);
        $count = StockCount::with('lines')->firstOrFail();
        $this->actingAs($admin)->put("/inventory/counts/{$count->id}", ['counted' => [$count->lines->first()->id => -3]])->assertSessionHasErrors('counted.'.$count->lines->first()->id);
    }

    public function test_losses_and_valuation_read_from_the_stock_ledger(): void
    {
        [$company, $admin, $product, $main] = $this->stocked();
        $ledger = app(StockLedger::class);
        $now = CarbonImmutable::now($company->timezone);
        $ledger->adjust($company, $product, $main, '-4', 'damage', $now, note: 'Dropped pallet');
        $ledger->adjust($company, $product, $main, '-2', 'spoilage', $now);
        $ledger->adjust($company, $product, $main, '3', 'found', $now); // a gain is not a loss

        $this->actingAs($admin)->get('/inventory/losses')->assertInertia(fn (Assert $p) => $p->component('inventory/Losses')
            ->where('total', '60.00')->where('thisMonth', '60.00')->has('causes', 2)->where('causes.0.reason', 'damage')->has('register', 2));
        $this->actingAs($admin)->get('/inventory/valuation')->assertInertia(fn (Assert $p) => $p->component('inventory/Valuation')
            ->where('total', '970.00')->where('items.0.average_cost', '10.0000')->where('items.0.share', 100));
        $this->actingAs($admin)->get('/inventory')->assertInertia(fn (Assert $p) => $p->component('inventory/Overview')
            ->where('kpis.value', '970.00')->where('kpis.losses', '60.00')->where('flow.adjustments', 3));
    }

    public function test_returned_goods_leave_stock_at_cost(): void
    {
        [$company, , $product, $main] = $this->stocked();
        $m = app(StockLedger::class)->returnToVendor($company, $product, $main, '10', CarbonImmutable::parse('2026-03-05'), 'RTV-1');

        $this->assertSame(['vendor_return', '-100.00', '90.0000'], [$m->type, (string) $m->value, (string) $m->balance_quantity]);
    }

    public function test_the_new_tabs_respect_permissions_and_module_switches(): void
    {
        [$company] = $this->stocked();
        $viewer = $this->userWithPermissions($company, ['inventory.stock.view']);

        foreach (['replenishment', 'counts', 'losses', 'valuation'] as $page) {
            $this->actingAs($viewer)->get("/inventory/{$page}")->assertForbidden();
        }
        $this->actingAs($viewer)->post('/inventory/counts', [])->assertForbidden();
        $this->actingAs($viewer)->get('/inventory')->assertOk();

        $other = $this->makeCompany('Other');
        $this->enableModules($other, 'products');
        $this->actingAs($this->userWithRole($other))->get('/inventory')->assertNotFound();
    }
}
