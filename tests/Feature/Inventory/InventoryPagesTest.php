<?php

namespace Tests\Feature\Inventory;

use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class InventoryPagesTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function setUpCompany(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'products', 'inventory');

        return [$company, $this->userWithRole($company), $this->makeProduct($company), $this->mainWarehouse($company)];
    }

    public function test_inventory_needs_products_and_seeds_a_default_warehouse(): void
    {
        $company = $this->makeCompany();

        try {
            app(CompanyModules::class)->enable($company, 'inventory');
            $this->fail('Inventory enabled without Products.');
        } catch (ValidationException) {
        }
        $this->enableModules($company, 'products', 'inventory');

        $this->assertTrue($this->mainWarehouse($company)->is_default);
    }

    public function test_opening_stock_adjustment_and_transfer_through_the_pages(): void
    {
        [$company, $admin, $product, $main] = $this->setUpCompany();
        $annex = $this->makeWarehouse($company);

        $this->actingAs($admin)->post('/inventory/stock/opening', ['product_id' => $product->id, 'warehouse_id' => $main->id, 'date' => '2026-03-10', 'quantity' => '10', 'unit_cost' => '25'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/inventory/stock/adjust', ['product_id' => $product->id, 'warehouse_id' => $main->id, 'date' => '2026-03-11', 'quantity' => '-2', 'reason' => 'damage'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/inventory/stock/transfer', ['product_id' => $product->id, 'from_id' => $main->id, 'to_id' => $annex->id, 'date' => '2026-03-12', 'quantity' => '3'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p
            ->component('inventory/Stock')->where('totalValue', '200.00')->has('balances.data', 2));
        $this->actingAs($admin)->get('/inventory/movements?type=transfer_in')->assertInertia(fn (Assert $p) => $p
            ->component('inventory/Movements')->has('movements.data', 1)->where('movements.data.0.value', '75.00'));
    }

    public function test_rule_breaks_come_back_as_form_errors_and_change_nothing(): void
    {
        [$company, $admin, $product, $main] = $this->setUpCompany();
        $annex = $this->makeWarehouse($company);
        $base = ['product_id' => $product->id, 'warehouse_id' => $main->id, 'date' => '2026-03-10'];

        $this->actingAs($admin)->post('/inventory/stock/adjust', $base + ['quantity' => '-5', 'reason' => 'theft'])->assertSessionHasErrors('quantity'); // nothing on hand
        $this->actingAs($admin)->post('/inventory/stock/adjust', $base + ['quantity' => '0', 'reason' => 'theft'])->assertSessionHasErrors('quantity');
        $this->actingAs($admin)->post('/inventory/stock/adjust', $base + ['quantity' => '1', 'reason' => 'whim'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post('/inventory/stock/opening', $base + ['quantity' => '1', 'unit_cost' => '-1'])->assertSessionHasErrors('unit_cost');
        $this->actingAs($admin)->post('/inventory/stock/opening', ['date' => '2020-01-01', 'quantity' => '1', 'unit_cost' => '1'] + $base)->assertSessionHasErrors('quantity'); // no fiscal period
        $this->actingAs($admin)->post('/inventory/stock/transfer', ['product_id' => $product->id, 'from_id' => $main->id, 'to_id' => $main->id, 'date' => '2026-03-10', 'quantity' => '1'])->assertSessionHasErrors('to_id');
        $this->actingAs($admin)->post('/inventory/stock/transfer', ['product_id' => $product->id, 'from_id' => $main->id, 'to_id' => $annex->id, 'date' => '2026-03-10', 'quantity' => '1'])->assertSessionHasErrors('quantity');

        $this->assertSame(0, StockMovement::count());
    }

    public function test_another_companys_records_are_refused(): void
    {
        [, $adminA, $productA, $mainA] = $this->setUpCompany('A');
        [$b, , $productB, $mainB] = $this->setUpCompany('B');

        $this->actingAs($adminA)->post('/inventory/stock/opening', ['product_id' => $productB->id, 'warehouse_id' => $mainA->id, 'date' => '2026-03-10', 'quantity' => '1', 'unit_cost' => '1'])->assertSessionHasErrors('product_id');
        $this->actingAs($adminA)->post('/inventory/stock/opening', ['product_id' => $productA->id, 'warehouse_id' => $mainB->id, 'date' => '2026-03-10', 'quantity' => '1', 'unit_cost' => '1'])->assertSessionHasErrors('warehouse_id');
        $this->actingAs($adminA)->put("/inventory/warehouses/{$mainB->id}", ['name' => 'Hijacked'])->assertNotFound();
        $this->assertSame(0, StockBalance::withoutGlobalScopes()->count());
    }

    public function test_warehouse_rules(): void
    {
        [$company, $admin, $product, $main] = $this->setUpCompany();

        $this->actingAs($admin)->post('/inventory/warehouses', ['code' => 'annex', 'name' => 'Annex', 'is_default' => true])->assertSessionHasNoErrors();
        $annex = Warehouse::where('code', 'ANNEX')->firstOrFail();
        $this->assertTrue($annex->is_default);
        $this->assertFalse($main->fresh()->is_default);
        $this->actingAs($admin)->post('/inventory/warehouses', ['code' => 'MAIN', 'name' => 'Dup'])->assertSessionHasErrors('code');

        $this->actingAs($admin)->put("/inventory/warehouses/{$annex->id}", ['name' => 'Annex', 'is_active' => false])->assertSessionHasErrors('is_active'); // default
        $this->actingAs($admin)->post('/inventory/stock/opening', ['product_id' => $product->id, 'warehouse_id' => $main->id, 'date' => '2026-03-10', 'quantity' => '2', 'unit_cost' => '5']);
        $this->actingAs($admin)->put("/inventory/warehouses/{$main->id}", ['name' => 'Main', 'is_active' => false])->assertSessionHasErrors('is_active'); // holds stock
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        [$company, , $product, $main] = $this->setUpCompany();
        $viewer = $this->userWithPermissions($company, ['inventory.stock.view', 'inventory.movements.view']);
        $clerk = $this->userWithPermissions($company, ['inventory.stock.view', 'inventory.stock.transfer']);
        $row = ['product_id' => $product->id, 'warehouse_id' => $main->id, 'date' => '2026-03-10', 'quantity' => '1', 'unit_cost' => '1'];

        $this->actingAs($viewer)->get('/inventory/stock')->assertOk();
        $this->actingAs($viewer)->post('/inventory/stock/opening', $row)->assertForbidden();
        $this->actingAs($viewer)->get('/inventory/warehouses')->assertForbidden();
        $this->actingAs($clerk)->post('/inventory/stock/adjust', $row + ['reason' => 'found'])->assertForbidden();
        $this->actingAs($clerk)->get('/inventory/movements')->assertForbidden();
    }

    public function test_the_warehouse_role_runs_inventory_and_the_auditor_only_reads(): void
    {
        [$company, , $product, $main] = $this->setUpCompany();
        $keeper = $this->userWithRole($company, 'Warehouse');
        $auditor = $this->userWithRole($company, 'External auditor');
        $row = ['product_id' => $product->id, 'warehouse_id' => $main->id, 'date' => '2026-03-10', 'quantity' => '4', 'unit_cost' => '2'];

        $this->actingAs($keeper)->post('/inventory/stock/opening', $row)->assertSessionHasNoErrors();
        $this->actingAs($auditor)->get('/inventory/movements')->assertOk();
        $this->actingAs($auditor)->post('/inventory/stock/opening', $row)->assertForbidden();
    }

    public function test_pages_are_not_found_when_inventory_is_off(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->get('/inventory/stock')->assertNotFound();
        $this->actingAs($admin)->post('/inventory/stock/opening', [])->assertNotFound();
    }
}
