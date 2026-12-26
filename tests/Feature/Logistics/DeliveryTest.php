<?php

namespace Tests\Feature\Logistics;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\InventoryReconciliation;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

/** Logistics works with only Products and Inventory switched on; Accounting and Purchasing are optional extras. */
class DeliveryTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function world(string ...$extra): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'products', 'inventory', 'logistics', ...$extra);
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company);
        $main = $this->mainWarehouse($company);
        app(StockLedger::class)->opening($company, $product, $main, '100', '10', CarbonImmutable::parse('2026-03-01'));
        $truck = Vehicle::withoutGlobalScopes()->create(['company_id' => $company->id, 'plate' => 'NBC 1234', 'description' => 'Isuzu Elf', 'capacity_kg' => 3000, 'driver' => 'Ramon', 'status' => 'available']);

        return [$company, $admin, $product, $main, $truck];
    }

    private function newDelivery($admin, $product, $main, string $qty = '40'): Delivery
    {
        $this->actingAs($admin)->post('/logistics/deliveries', [
            'customer_name' => 'Mabini Grocers', 'address' => 'Mabini, Batangas', 'warehouse_id' => $main->id, 'scheduled_for' => '2026-03-10',
            'lines' => [['product_id' => $product->id, 'quantity' => $qty]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Delivery::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_a_delivery_reserves_stock_when_ready_and_removes_it_only_when_delivered(): void
    {
        [$company, $admin, $product, $main, $truck] = $this->world();
        $d = $this->newDelivery($admin, $product, $main);
        $this->get("/logistics/deliveries/{$d->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('logistics/Delivery')->where('delivery.number', $d->number)->has('delivery.lines', 1)->has('vehicles'));
        $this->assertSame('DR-2026-0001', $d->number);

        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/ready")->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p->where('balances.data.0.quantity', '100.0000')->where('balances.data.0.reserved', '40.0000'));
        $this->actingAs($admin)->get('/inventory')->assertInertia(fn (Assert $p) => $p->where('outgoing.deliveries', 1)->where('outgoing.items.0.reference', 'DR-2026-0001')->where('outgoing.items.0.quantity', '40.0000'));
        $this->actingAs($admin)->get('/inventory/outgoing')->assertInertia(fn (Assert $p) => $p->component('inventory/Flow')->has('rows', 1)->where('rows.0.reference', 'DR-2026-0001')->where('rows.0.status', 'ready')->where('rows.0.warehouse', 'MAIN')->where('rows.0.href', "/logistics/deliveries/{$d->id}"));

        // A second delivery cannot promise the same goods twice.
        $second = $this->newDelivery($admin, $product, $main, '70');
        $resp = $this->actingAs($admin)->post("/logistics/deliveries/{$second->id}/ready");
        $resp->assertSessionHasErrors('delivery');
        $this->assertSame(Delivery::DRAFT, $second->fresh()->status);

        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/load")->assertSessionHasErrors('delivery'); // no vehicle yet
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/schedule", ['vehicle_id' => $truck->id, 'date' => '2026-03-10', 'time' => '08:00'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/load")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/dispatch")->assertSessionHasNoErrors();
        $this->assertSame('on_trip', $truck->fresh()->status);
        $this->assertSame('100.0000', (string) StockBalance::withoutGlobalScopes()->value('quantity')); // still in the warehouse

        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/complete")->assertSessionHasNoErrors();
        $this->assertSame('60.0000', (string) StockBalance::withoutGlobalScopes()->value('quantity'));
        $this->assertSame('delivery', StockMovement::withoutGlobalScopes()->where('reference', 'DR-2026-0001')->value('type'));
        $this->assertSame('available', $truck->fresh()->status);

        // Delivered stock is no longer reserved, and the 70 can now be promised from the 60 left? No: 60 < 70.
        $this->actingAs($admin)->post("/logistics/deliveries/{$second->id}/ready")->assertSessionHasErrors('delivery');
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/complete")->assertSessionHasErrors('delivery'); // cannot deliver twice
        $this->assertSame('60.0000', (string) StockBalance::withoutGlobalScopes()->value('quantity'));
    }

    public function test_a_failed_delivery_releases_its_stock_and_can_be_rescheduled(): void
    {
        [, $admin, $product, $main, $truck] = $this->world();
        $d = $this->newDelivery($admin, $product, $main);
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/schedule", ['vehicle_id' => $truck->id, 'date' => '2026-03-10']);
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/ready");
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/load");
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/dispatch");

        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/fail", [])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/fail", ['reason' => 'Customer closed'])->assertSessionHasNoErrors();

        $this->assertSame('failed', $d->fresh()->status);
        $this->assertSame('available', $truck->fresh()->status);
        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p->where('balances.data.0.reserved', '0.0000'));
        $this->assertSame(0, StockMovement::withoutGlobalScopes()->where('type', 'delivery')->count());

        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/schedule", ['vehicle_id' => $truck->id, 'date' => '2026-03-12'])->assertSessionHasNoErrors();
        $this->assertSame('draft', $d->fresh()->status);
    }

    public function test_a_vehicle_in_maintenance_cannot_be_scheduled(): void
    {
        [, $admin, $product, $main, $truck] = $this->world();
        $truck->update(['status' => 'maintenance']);
        $d = $this->newDelivery($admin, $product, $main);

        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/schedule", ['vehicle_id' => $truck->id, 'date' => '2026-03-10'])->assertSessionHasErrors('delivery');
        $this->assertNull($d->fresh()->vehicle_id);
    }

    public function test_with_accounting_on_a_delivered_load_posts_cost_of_sales_and_the_ledger_still_reconciles(): void
    {
        [$company, $admin, $product, $main, $truck] = $this->world('accounting');
        $d = $this->newDelivery($admin, $product, $main, '40');
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/schedule", ['vehicle_id' => $truck->id, 'date' => '2026-03-10']);
        foreach (['ready', 'load', 'dispatch', 'complete'] as $step) {
            $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/{$step}")->assertSessionHasNoErrors();
        }

        $entry = JournalEntry::withoutGlobalScopes()->where('source', 'stock_movement')->orderByDesc('id')->firstOrFail();
        $lines = $entry->lines->mapWithKeys(fn ($l) => [$l->account->code => [(string) $l->debit, (string) $l->credit]]);
        $this->assertSame(['400.00', '0.00'], $lines['51000']);
        $this->assertSame(['0.00', '400.00'], $lines['11510']);
        $check = app(InventoryReconciliation::class)->check($company);
        $this->assertSame(['600.00', '600.00', '0.00'], [$check['stock'] ?? null, $check['gl'] ?? null, $check['difference'] ?? null]);
    }

    public function test_incoming_purchases_show_on_inventory_only_when_purchasing_is_on(): void
    {
        [, $admin] = $this->world();
        $this->actingAs($admin)->get('/inventory')->assertInertia(fn (Assert $p) => $p->where('incoming.orders', 0)->where('outgoing.deliveries', 0));
    }

    public function test_pages_render_and_permissions_and_module_switch_are_enforced(): void
    {
        [$company, $admin, , , $truck] = $this->world();
        foreach (['/logistics' => 'logistics/Overview', '/logistics/deliveries' => 'logistics/Deliveries', '/logistics/vehicles' => 'logistics/Vehicles', '/logistics/schedule?week=2026-03-10' => 'logistics/Schedule'] as $url => $component) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component($component));
        }
        $this->actingAs($admin)->get('/logistics/schedule?week=2026-03-10')->assertInertia(fn (Assert $p) => $p->where('board.days.0.date', '2026-03-09')->where('board.rows.0.vehicle.plate', $truck->plate));

        $sales = $this->userWithRole($company, 'Sales');
        $this->actingAs($sales)->get('/logistics/deliveries')->assertForbidden();
        $this->actingAs($sales)->post('/logistics/vehicles', ['plate' => 'X', 'description' => 'Y'])->assertForbidden();

        $other = $this->makeCompany('Other Co');
        $this->enableModules($other, 'products', 'inventory');
        $stranger = $this->userWithRole($other);
        $this->actingAs($stranger)->get('/logistics/deliveries')->assertStatus(404);
    }

    public function test_vehicle_plates_are_unique_per_company(): void
    {
        [, $admin] = $this->world();
        $this->actingAs($admin)->post('/logistics/vehicles', ['plate' => 'NBC 1234', 'description' => 'Dup'])->assertSessionHasErrors('plate');
        $this->actingAs($admin)->post('/logistics/vehicles', ['plate' => 'NDA 5678', 'description' => 'Isuzu', 'capacity_kg' => 1500])->assertSessionHasNoErrors();
        $this->assertSame(2, Vehicle::withoutGlobalScopes()->count());
    }
}
