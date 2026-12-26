<?php

namespace Tests\Feature\Sales;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Sales\Models\PriceRule;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\PriceEngine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function world(array $modules, bool $stock = true): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'sales', ...$modules);
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company, 'RICE-25', ['list_price' => '1000']);
        $customer = $this->makeCustomer($company);
        $main = null;
        if (in_array('inventory', $modules, true)) {
            $main = $this->mainWarehouse($company);
            if ($stock) {
                app(StockLedger::class)->opening($company, $product, $main, '100', '600', CarbonImmutable::parse('2026-03-01'));
            }
        }

        return [$company, $admin, $product, $customer, $main];
    }

    private function makeCustomer($company, string $name = 'Mabini Grocers', array $extra = []): Contact
    {
        return Contact::withoutGlobalScopes()->create($extra + ['company_id' => $company->id, 'name' => $name, 'kind' => 'company', 'is_customer' => true, 'is_active' => true, 'credit_limit' => 0]);
    }

    private function rule(array $attrs): PriceRule
    {
        return PriceRule::withoutGlobalScopes()->create($attrs + ['company_id' => Contact::withoutGlobalScopes()->value('company_id'), 'kind' => 'promo', 'audience' => 'all', 'is_active' => true]);
    }

    private function order($admin, $customer, $product, $main, string $qty = '10', array $extra = []): SalesOrder
    {
        $this->actingAs($admin)->post('/sales/orders', $extra + [
            'contact_id' => $customer->id, 'order_date' => '2026-03-10', 'warehouse_id' => $main?->id, 'delivery_address' => 'Mabini, Batangas',
            'lines' => [['product_id' => $product->id, 'quantity' => $qty]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return SalesOrder::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_draft_orders_and_quotations_change_customer_and_lines_in_place(): void
    {
        [$company, $admin, $product, $customer] = $this->world([]);
        $other = $this->makeCustomer($company, 'Barangay Coop');
        $corn = $this->makeProduct($company, 'CORN-50', ['list_price' => '500']);
        $order = $this->order($admin, $customer, $product, null, '2');

        $this->get("/sales/orders/{$order->id}")->assertInertia(fn (Assert $p) => $p->where('order.lines.0.product_id', $product->id)->has('products')->has('customers'));
        $this->put("/sales/orders/{$order->id}", ['contact_id' => $other->id, 'order_date' => '2026-03-11', 'lines' => [['product_id' => $corn->id, 'quantity' => 3], ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 900]]])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([$other->id, '2400.00'], [$order->contact_id, (string) $order->subtotal]);
        $this->assertSame([$corn->id, $product->id], $order->lines()->orderBy('id')->pluck('product_id')->all());

        $this->post('/sales/quotations', ['contact_id' => $customer->id, 'quote_date' => '2026-03-10', 'valid_until' => '2026-04-10', 'lines' => [['product_id' => $product->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $q = Quotation::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->put("/sales/quotations/{$q->id}", ['contact_id' => $other->id, 'quote_date' => '2026-03-10', 'valid_until' => '2026-04-10', 'lines' => [['product_id' => $corn->id, 'quantity' => 4]]])->assertSessionHasNoErrors();
        $this->assertSame([$other->id, '2000.00'], [$q->fresh()->contact_id, (string) $q->fresh()->subtotal]);

        // Once approved, the order holds.
        $this->post("/sales/orders/{$order->id}/approve");
        $this->put("/sales/orders/{$order->id}", ['lines' => [['product_id' => $corn->id, 'quantity' => 1]]])->assertSessionHasErrors('lines');
    }

    public function test_a_draft_order_or_quotation_can_be_deleted_but_not_one_made_from_a_quotation(): void
    {
        [, $admin, $product, $customer] = $this->world([]);
        $order = $this->order($admin, $customer, $product, null, '2');
        $this->getJson("/foundation/records/sales_order/{$order->id}/deletion")->assertJson(['allowed' => true]);
        $this->delete("/foundation/records/sales_order/{$order->id}")->assertRedirect('/sales/orders');
        $this->assertSoftDeleted($order);

        $this->post('/sales/quotations', ['contact_id' => $customer->id, 'quote_date' => '2026-03-10', 'valid_until' => now()->addMonth()->toDateString(), 'lines' => [['product_id' => $product->id, 'quantity' => 1]]]);
        $q = Quotation::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->post("/sales/quotations/{$q->id}/send");
        $this->delete("/foundation/records/quotation/{$q->id}")->assertSessionHasErrors('delete');
        $this->post("/sales/quotations/{$q->id}/accept");
        $this->post("/sales/quotations/{$q->id}/convert")->assertSessionHasNoErrors();
        $fromQuote = SalesOrder::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->getJson("/foundation/records/sales_order/{$fromQuote->id}/deletion")->assertJson(['allowed' => false]);
        $this->delete("/foundation/records/sales_order/{$fromQuote->id}")->assertSessionHasErrors('delete');

        $this->post('/sales/quotations', ['contact_id' => $customer->id, 'quote_date' => '2026-03-10', 'valid_until' => now()->addMonth()->toDateString(), 'lines' => [['product_id' => $product->id, 'quantity' => 1]]]);
        $draft = Quotation::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->delete("/foundation/records/quotation/{$draft->id}")->assertRedirect('/sales/quotations');
        $this->assertSoftDeleted($draft);
    }

    public function test_the_best_single_rule_wins_and_rules_never_stack(): void
    {
        [$company, , $product, $customer] = $this->world([]);
        $engine = app(PriceEngine::class);
        $this->rule(['name' => 'Everyone 5%', 'rule' => 'percent', 'percent' => 5]);
        $this->rule(['name' => 'Bulk 20+', 'rule' => 'volume', 'percent' => 10, 'min_quantity' => 20, 'product_id' => $product->id]);
        $this->rule(['name' => 'Buy 10 get 1', 'rule' => 'free_goods', 'buy_quantity' => 10, 'get_quantity' => 1, 'product_id' => $product->id, 'kind' => 'promo']);
        $this->rule(['name' => 'Expired', 'rule' => 'percent', 'percent' => 50, 'valid_to' => '2026-01-01']);
        $this->rule(['name' => 'Off', 'rule' => 'percent', 'percent' => 60, 'is_active' => false]);
        $this->rule(['name' => 'Members only', 'rule' => 'percent', 'percent' => 15, 'audience' => 'type', 'customer_type' => 'member', 'kind' => 'price_list']);

        $q = fn (string $qty) => $engine->quote($company, $customer->id, $product, $qty, '2026-03-10');
        $this->assertSame(['950.0000', 'Everyone 5%'], [$q('5')['unit'], $q('5')['rule']]);
        $this->assertSame(['900.0000', 'Bulk 20+'], [$q('20')['unit'], $q('20')['rule']]);
        // 100 units: 10% off saves 10,000; 10 free units are worth 10,000 too, and the earlier rule wins a tie.
        $this->assertSame('Bulk 20+', $q('100')['rule']);
        $this->assertSame(['1000.0000', '1.0000', 'Buy 10 get 1'], [$q('10')['unit'], $q('10')['free'], $q('10')['rule']]); // a free unit (₱1,000) beats 5% (₱500)

        $member = $this->makeCustomer($company, 'Member Joe', ['is_member' => true]);
        $this->assertSame(['850.0000', 'Members only'], [$engine->quote($company, $member->id, $product, '5', '2026-03-10')['unit'], $engine->quote($company, $member->id, $product, '5', '2026-03-10')['rule']]);
    }

    public function test_quotation_becomes_an_order_priced_by_the_rules_and_vat_is_added(): void
    {
        [$company, $admin, $product, $customer] = $this->world([]);
        $this->rule(['name' => 'Everyone 10%', 'rule' => 'percent', 'percent' => 10]);

        $this->actingAs($admin)->post('/sales/quotations', ['contact_id' => $customer->id, 'quote_date' => now()->toDateString(), 'valid_until' => now()->addDays(30)->toDateString(), 'lines' => [['product_id' => $product->id, 'quantity' => 10]]])->assertSessionHasNoErrors();
        $q = Quotation::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['QT-2026-0001', '9000.00', '1080.00', '10080.00'], [$q->number, (string) $q->subtotal, (string) $q->tax_total, (string) $q->total]);

        $this->actingAs($admin)->post("/sales/quotations/{$q->id}/convert")->assertSessionHasErrors('document'); // not accepted yet
        $this->actingAs($admin)->post("/sales/quotations/{$q->id}/accept")->assertSessionHasErrors('document'); // still a draft
        $this->actingAs($admin)->post("/sales/quotations/{$q->id}/send")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/quotations/{$q->id}/accept")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/quotations/{$q->id}/convert")->assertRedirect('/sales/orders/1');

        $order = SalesOrder::withoutGlobalScopes()->firstOrFail();
        $this->get("/sales/orders/{$order->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('sales/SalesOrder')->where('order.number', $order->number)->where('order.from_quote', true)->has('order.lines', 1));
        // Quotation → Sales order → Invoice, the same trail on both pages.
        $this->get("/sales/orders/{$order->id}")->assertInertia(fn (Assert $p) => $p
            ->where('order.trail.0.docs.0.number', $q->number)->where('order.trail.1.docs.0.number', $order->number)->has('order.trail.2.docs', 0));
        $this->get("/sales/quotations/{$q->id}")->assertInertia(fn (Assert $p) => $p->where('quotation.trail.1.docs.0.href', "/sales/orders/{$order->id}"));
        $this->put("/sales/orders/{$order->id}", ['delivery_address' => 'Bodega 2', 'notes' => 'Call first'])->assertSessionHasNoErrors();
        $this->assertSame('Bodega 2', $order->fresh()->delivery_address);
        $this->get("/sales/quotations/{$q->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('sales/Quotation')->where('quotation.status', 'converted')->where('quotation.order.id', $order->id));
        $this->put("/sales/quotations/{$q->id}", ['valid_until' => now()->addDays(60)->toDateString()])->assertSessionHasErrors('status'); // no longer a draft
        $this->assertSame(['SO-2026-0001', 'draft', '10080.00', $q->id], [$order->number, $order->status, (string) $order->total, $order->quotation_id]);
        $this->assertSame('converted', $q->fresh()->status);
    }

    public function test_approving_reserves_stock_and_refuses_what_cannot_be_promised(): void
    {
        [, $admin, $product, $customer, $main] = $this->world(['inventory']);
        $a = $this->order($admin, $customer, $product, $main, '60');
        $b = $this->order($admin, $customer, $product, $main, '50');

        $this->actingAs($admin)->post("/sales/orders/{$a->id}/approve")->assertSessionHasNoErrors();
        $this->put("/sales/orders/{$a->id}", ['notes' => 'Too late'])->assertSessionHasErrors('status'); // approved orders are locked
        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p->where('balances.data.0.quantity', '100.0000')->where('balances.data.0.reserved', '60.0000'));
        $this->actingAs($admin)->get('/inventory')->assertInertia(fn (Assert $p) => $p->where('outgoing.items.0.reference', $a->number));
        $this->actingAs($admin)->get('/inventory/outgoing')->assertInertia(fn (Assert $p) => $p->where('rows.0.reference', $a->number)->where('rows.0.href', "/sales/orders/{$a->id}"));

        $this->actingAs($admin)->post("/sales/orders/{$b->id}/approve")->assertSessionHasErrors('document'); // only 40 left to promise
        $this->actingAs($admin)->post("/sales/orders/{$a->id}/cancel")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$b->id}/approve")->assertSessionHasNoErrors(); // the cancelled order let go of its stock
    }

    public function test_credit_hold_and_credit_limit_stop_an_order(): void
    {
        [$company, $admin, $product, $customer, $main] = $this->world(['inventory']);
        $customer->update(['credit_limit' => 15000]);
        $a = $this->order($admin, $customer, $product, $main, '10'); // ₱11,200 with VAT
        $b = $this->order($admin, $customer, $product, $main, '5');  // ₱5,600

        $this->actingAs($admin)->post("/sales/orders/{$a->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$b->id}/approve")->assertSessionHasErrors('document'); // 16,800 > 15,000

        $customer->update(['credit_limit' => 0]);
        $this->actingAs($admin)->put("/sales/customers/{$customer->id}", ['customer_type' => 'trade', 'credit_hold' => true, 'hold_reason' => 'Past due'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$b->id}/approve")->assertSessionHasErrors('document');
        $this->actingAs($admin)->put("/sales/customers/{$customer->id}", ['customer_type' => 'trade', 'credit_hold' => false])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$b->id}/approve")->assertSessionHasNoErrors();
    }

    public function test_without_logistics_an_order_delivers_straight_from_stock(): void
    {
        [, $admin, $product, $customer, $main] = $this->world(['inventory']);
        $o = $this->order($admin, $customer, $product, $main, '30');
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/deliver")->assertSessionHasErrors('document'); // not approved
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/approve");
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/send")->assertSessionHasErrors('document'); // no Logistics
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/deliver")->assertSessionHasNoErrors();

        $this->assertSame('70.0000', (string) StockBalance::withoutGlobalScopes()->value('quantity'));
        $this->assertSame('delivery', StockMovement::withoutGlobalScopes()->where('type', 'delivery')->value('type'));
        $this->assertSame('delivered', $o->fresh()->status);
        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p->where('balances.data.0.reserved', '0.0000'));
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/deliver")->assertSessionHasErrors('document');
    }

    public function test_with_logistics_a_delivery_is_made_from_the_order_and_updates_it(): void
    {
        [, $admin, $product, $customer, $main] = $this->world(['inventory', 'logistics']);
        $o = $this->order($admin, $customer, $product, $main, '30');
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/deliver")->assertSessionHasErrors('document'); // Logistics does it

        $this->actingAs($admin)->post("/sales/orders/{$o->id}/send")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/send")->assertSessionHasErrors('document'); // already on a delivery
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/cancel")->assertSessionHasErrors('document'); // delivery still open

        $d = Delivery::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['sales_order', $o->id, $o->number], [$d->source_type, $d->source_id, $d->reference]);
        // Reserved once (by the order), not twice.
        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p->where('balances.data.0.reserved', '30.0000'));
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/ready")->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/inventory/stock')->assertInertia(fn (Assert $p) => $p->where('balances.data.0.reserved', '30.0000'));

        $truck = Vehicle::withoutGlobalScopes()->create(['company_id' => $o->company_id, 'plate' => 'NBC 1', 'description' => 'Truck', 'status' => 'available']);
        $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/schedule", ['vehicle_id' => $truck->id, 'date' => '2026-03-10']);
        foreach (['load', 'dispatch', 'complete'] as $step) {
            $this->actingAs($admin)->post("/logistics/deliveries/{$d->id}/{$step}")->assertSessionHasNoErrors();
        }
        $this->assertSame('delivered', $o->fresh()->status);
        $this->assertSame('30.0000', (string) $o->lines()->value('delivered_quantity'));
        $this->assertSame('70.0000', (string) StockBalance::withoutGlobalScopes()->value('quantity'));
    }

    public function test_sales_works_alone_without_inventory_or_logistics(): void
    {
        [, $admin, $product, $customer] = $this->world([]);
        $o = $this->order($admin, $customer, $product, null, '5');
        $this->actingAs($admin)->post("/sales/orders/{$o->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $o->fresh()->status);
        foreach (['/sales', '/sales/customers', '/sales/quotations', '/sales/orders', '/sales/pricing'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_price_check_and_permissions(): void
    {
        [$company, $admin, $product, $customer] = $this->world([]);
        $this->rule(['name' => 'Everyone 10%', 'rule' => 'percent', 'percent' => 10]);
        $this->actingAs($admin)->getJson("/sales/pricing/check?contact_id={$customer->id}&product_id={$product->id}&quantity=3")->assertOk()->assertJson(['unit' => '900.0000', 'rule' => 'Everyone 10%', 'total' => '2700.00']);

        $this->actingAs($admin)->post('/sales/pricing', ['name' => 'Rice deal', 'kind' => 'deal', 'audience' => 'customer', 'contact_id' => $customer->id, 'rule' => 'fixed', 'fixed_price' => 800, 'product_id' => $product->id])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/sales/pricing', ['name' => 'Bad', 'kind' => 'promo', 'audience' => 'all', 'rule' => 'volume', 'percent' => 5])->assertSessionHasErrors('min_quantity');

        $warehouse = $this->userWithRole($company, 'Warehouse');
        $this->actingAs($warehouse)->get('/sales/orders')->assertOk();
        $this->actingAs($warehouse)->post('/sales/orders', [])->assertForbidden();
        $this->actingAs($warehouse)->get('/sales/pricing')->assertForbidden();
    }
}
