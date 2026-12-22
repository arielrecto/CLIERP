<?php

namespace Tests\Feature\Sales;

use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Sales\Models\Commission;
use App\Modules\Sales\Models\CommissionPlan;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\CommissionPlans;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class CommissionTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    public function test_each_plan_kind_works_out_its_own_amount(): void
    {
        $calc = app(CommissionPlans::class);
        $plan = fn (array $a) => new CommissionPlan($a + ['rate' => 0]);
        $this->assertSame('500.00', $calc->amount($plan(['kind' => 'flat', 'rate' => '5']), '10000.00', '10', '0.00'));
        // Tiered: 5% of the first 20,000 target, 8% of the 5,000 beyond it.
        $this->assertSame('1400.00', $calc->amount($plan(['kind' => 'tiered', 'rate' => '5', 'over_target_rate' => '8']), '25000.00', '10', '20000.00'));
        $this->assertSame('500.00', $calc->amount($plan(['kind' => 'tiered', 'rate' => '5', 'over_target_rate' => '8']), '10000.00', '10', '20000.00'));
        $this->assertSame('1200.00', $calc->amount($plan(['kind' => 'bonus', 'rate' => '2', 'bonus' => '1000']), '10000.00', '10', '10000.00'));
        $this->assertSame('200.00', $calc->amount($plan(['kind' => 'bonus', 'rate' => '2', 'bonus' => '1000']), '10000.00', '10', '20000.00'));
        $this->assertSame('150.00', $calc->amount($plan(['kind' => 'per_unit', 'per_unit' => '15']), '10000.00', '10.0000', '0.00'));
        $this->assertSame('0.00', $calc->amount($plan(['kind' => 'flat', 'rate' => '5']), '-1000.00', '-1', '0.00'));
    }

    public function test_commission_is_released_on_payment_net_of_credit_notes_approved_then_paid(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'inventory', 'accounting', 'sales');
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company, 'RICE-25', ['list_price' => '1000']);
        $main = $this->mainWarehouse($company);
        app(StockLedger::class)->opening($company, $product, $main, '100', '600', CarbonImmutable::parse('2026-03-01'));
        $customer = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Mabini Grocers', 'kind' => 'company', 'is_customer' => true, 'is_active' => true, 'credit_limit' => 0]);

        $this->actingAs($admin)->post('/sales/commission-plans', ['name' => 'Flat 5', 'kind' => 'flat', 'rate' => '5'])->assertSessionHasNoErrors();
        $plan = CommissionPlan::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($admin)->post('/sales/salespeople', ['name' => 'Ana Reyes', 'monthly_target' => '0', 'commission_plan_id' => $plan->id])->assertSessionHasNoErrors();
        $ana = Salesperson::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($admin)->post('/sales/orders', ['contact_id' => $customer->id, 'salesperson_id' => $ana->id, 'order_date' => '2026-03-10', 'warehouse_id' => $main->id, 'delivery_address' => 'Mabini', 'lines' => [['product_id' => $product->id, 'quantity' => '10']]])->assertSessionHasNoErrors();
        $order = SalesOrder::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($ana->id, $order->salesperson_id);
        $this->actingAs($admin)->post("/sales/orders/{$order->id}/approve");
        $this->actingAs($admin)->post("/sales/orders/{$order->id}/deliver");
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12']);
        $invoice = SalesInvoice::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($ana->id, $invoice->salesperson_id);
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/post");
        $line = $invoice->lines()->firstOrFail();
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/credit", ['note_date' => '2026-03-15', 'reason' => 'Torn', 'lines' => [['invoice_line_id' => $line->id, 'quantity' => '2']]])->assertSessionHasNoErrors();

        $generate = fn (string $month) => $this->actingAs($admin)->post('/sales/commissions', ['salesperson_id' => $ana->id, 'month' => $month]);
        // Not paid yet, so nothing is released for March.
        $generate('2026-03')->assertSessionHasNoErrors();
        $this->assertSame('0.00', (string) Commission::withoutGlobalScopes()->value('amount'));

        // The customer pays what is left (8 sacks); March is regenerated: net sales 10,000 − 2,000 = 8,000 → 5% = 400.
        $invoice->refresh();
        $this->actingAs($admin)->post('/sales/receipts', ['contact_id' => $customer->id, 'receipt_date' => '2026-03-20', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => $invoice->balance()]]])->assertSessionHasNoErrors();
        $generate('2026-03')->assertSessionHasNoErrors();
        $c = Commission::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['8000.00', '8.0000', '400.00', 'draft'], [(string) $c->net_sales, (string) $c->units, (string) $c->amount, $c->status]);
        $this->assertSame(2, $c->lines()->count());

        $ledger = app(LedgerReport::class);
        $this->actingAs($admin)->post("/sales/commissions/{$c->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('400.00', $ledger->balance($company, '72260'));
        $this->assertSame('400.00', $ledger->balance($company, '21290'));
        $generate('2026-03')->assertSessionHasErrors('salesperson_id'); // approved months are final
        $this->actingAs($admin)->post("/sales/commissions/{$c->id}/pay", ['paid_on' => '2026-04-05', 'account' => '72260'])->assertSessionHasErrors('account');
        $this->actingAs($admin)->post("/sales/commissions/{$c->id}/pay", ['paid_on' => '2026-04-05', 'account' => '11110'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $ledger->balance($company, '21290'));
        $this->assertSame('paid', $c->fresh()->status);

        // Nothing new counts twice.
        $generate('2026-04')->assertSessionHasNoErrors();
        $this->assertSame('0.00', (string) Commission::withoutGlobalScopes()->whereDate('month', '2026-04-01')->value('amount'));
        $this->actingAs($admin)->get('/sales/commissions')->assertInertia(fn (Assert $p) => $p->component('sales/Commissions')->has('commissions.data', 2));
        $this->actingAs($admin)->get('/sales/salespeople')->assertOk();
    }

    public function test_a_salesperson_needs_a_plan_and_permissions_apply(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'sales');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->post('/sales/salespeople', ['name' => 'No Plan', 'territory' => null, 'monthly_target' => null, 'commission_plan_id' => null])->assertSessionHasNoErrors(); // a form sends blanks as null
        $person = Salesperson::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($admin)->post('/sales/commissions', ['salesperson_id' => $person->id, 'month' => '2026-03'])->assertSessionHasErrors('salesperson_id');
        $this->actingAs($admin)->post('/sales/salespeople', ['name' => 'No Plan'])->assertSessionHasErrors('name'); // unique

        $viewer = $this->userWithPermissions($company, ['sales.orders.view']);
        $this->actingAs($viewer)->get('/sales/commissions')->assertForbidden();
        $this->actingAs($viewer)->post('/sales/salespeople', ['name' => 'X'])->assertForbidden();
    }
}
