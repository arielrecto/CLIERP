<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\Receipt;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class ReceivablesTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    /** @return array{0: Company, 1: User, 2: SalesOrder} */
    private function deliveredOrder(array $modules, string $qty = '10', bool $deliver = true): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'sales', 'inventory', ...$modules);
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company, 'RICE-25', ['list_price' => '1000']);
        $customer = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Mabini Grocers', 'kind' => 'company', 'is_customer' => true, 'is_active' => true, 'credit_limit' => 0]);
        $main = $this->mainWarehouse($company);
        app(StockLedger::class)->opening($company, $product, $main, '100', '600', CarbonImmutable::parse('2026-03-01'));
        $this->actingAs($admin)->post('/sales/orders', ['contact_id' => $customer->id, 'order_date' => '2026-03-10', 'warehouse_id' => $main->id, 'delivery_address' => 'Mabini', 'lines' => [['product_id' => $product->id, 'quantity' => $qty]]])->assertSessionHasNoErrors();
        $order = SalesOrder::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post("/sales/orders/{$order->id}/approve")->assertSessionHasNoErrors();
        if ($deliver) {
            $this->actingAs($admin)->post("/sales/orders/{$order->id}/deliver")->assertSessionHasNoErrors();
        }

        return [$company, $admin, $order];
    }

    private function balance(string $code): string
    {
        $id = Account::withoutGlobalScopes()->where('code', $code)->value('id');
        $l = JournalLine::withoutGlobalScopes()->where('account_id', $id);

        return bcsub((string) $l->sum('debit'), (string) $l->sum('credit'), 2);
    }

    public function test_a_draft_invoice_edits_its_lines_within_what_was_delivered(): void
    {
        [, $admin, $order] = $this->deliveredOrder([], '10');
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::withoutGlobalScopes()->latest('id')->firstOrFail();
        $line = $order->lines()->firstOrFail();
        $this->get("/sales/invoices/{$invoice->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('orderLines.0.open', '10.0000')->where('invoice.lines.0.order_line_id', $line->id));

        $this->put("/sales/invoices/{$invoice->id}", ['invoice_date' => '2026-03-13', 'due_date' => '2026-04-13', 'lines' => [['order_line_id' => $line->id, 'quantity' => 4, 'unit_price' => 950]]])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(['2026-03-13', '3800.00', '4.0000'], [$invoice->invoice_date->toDateString(), (string) $invoice->subtotal, (string) $line->fresh()->invoiced_quantity]);
        // Never more than was delivered.
        $this->put("/sales/invoices/{$invoice->id}", ['due_date' => '2026-04-13', 'lines' => [['order_line_id' => $line->id, 'quantity' => 11]]])->assertSessionHasErrors('lines');
        $this->assertSame('4.0000', (string) $line->fresh()->invoiced_quantity);

        $this->post("/sales/invoices/{$invoice->id}/post")->assertSessionHasNoErrors();
        $this->put("/sales/invoices/{$invoice->id}", ['due_date' => '2026-04-13', 'lines' => [['order_line_id' => $line->id, 'quantity' => 1]]])->assertSessionHasErrors('lines');
    }

    public function test_the_new_invoice_sheet_offers_only_goods_delivered_and_not_yet_invoiced(): void
    {
        [, $admin, $order] = $this->deliveredOrder([], '10', false);
        // Approved but nothing delivered: there is nothing to bill yet.
        $this->actingAs($admin)->get('/sales/invoices/create')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sales/Invoice')->where('invoice', null)->has('orders', 0));

        $this->actingAs($admin)->post("/sales/orders/{$order->id}/deliver")->assertSessionHasNoErrors();
        $this->get("/sales/invoices/create?order={$order->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->has('orders', 1)->where('orders.0.id', $order->id)->where('orders.0.lines.0.quantity', '10.0000')->where('order_id', (string) $order->id));

        $this->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasNoErrors();
        $this->get('/sales/invoices/create')->assertInertia(fn (AssertableInertia $p) => $p->has('orders', 0));
    }

    public function test_invoice_post_pay_credit_and_deposit_flow_posts_the_right_journals(): void
    {
        [, $admin, $order] = $this->deliveredOrder(['accounting']);
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('draft', $invoice->status);
        $this->assertSame('2026-03-12', $invoice->invoice_date->toDateString());
        $this->get("/sales/invoices/{$invoice->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sales/Invoice')->where('invoice.number', $invoice->number)->where('invoice.order.id', $order->id)->has('invoice.lines', 1));
        $this->get("/sales/invoices/{$invoice->id}")->assertInertia(fn (AssertableInertia $p) => $p // an order made directly: no quotation yet on the trail
            ->has('invoice.trail.0.docs', 0)->where('invoice.trail.1.docs.0.number', $order->number)->where('invoice.trail.2.docs.0.number', $invoice->number));
        $this->put("/sales/invoices/{$invoice->id}", ['due_date' => '2026-04-30', 'notes' => 'Net 30'])->assertSessionHasNoErrors();
        $this->assertSame('2026-04-30', $invoice->fresh()->due_date->toDateString());
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasErrors('sales_order_id'); // all invoiced

        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/post")->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->put("/sales/invoices/{$invoice->id}", ['due_date' => '2026-05-30'])->assertSessionHasErrors('status'); // posted invoices are locked
        $this->assertSame('posted', $invoice->status);
        $this->assertNotNull($invoice->journal_number);
        $total = (string) $invoice->total;
        $this->assertSame($total, $this->balance('11250'));
        $this->assertSame(bcmul((string) $invoice->subtotal, '-1', 2), $this->balance('40310'));
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/post")->assertSessionHasErrors('document');

        // Credit note: 2 of 10 sacks back.
        $line = $invoice->lines()->firstOrFail();
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/credit", ['note_date' => '2026-03-14', 'reason' => 'Damaged', 'lines' => [['invoice_line_id' => $line->id, 'quantity' => '11']]])->assertSessionHasErrors('lines');
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/credit", ['note_date' => '2026-03-14', 'reason' => 'Damaged', 'lines' => [['invoice_line_id' => $line->id, 'quantity' => '2']]])->assertSessionHasNoErrors();
        $note = CreditNote::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($note->total, $invoice->fresh()->credited_amount);
        $this->assertSame(bcsub($total, (string) $note->total, 2), $this->balance('11250'));
        $this->assertSame((string) $note->subtotal, $this->balance('40330'));

        // Cash payment waits in 11120 until deposited.
        $owed = $invoice->fresh()->balance();
        $this->actingAs($admin)->post('/sales/receipts', ['contact_id' => $invoice->contact_id, 'receipt_date' => '2026-03-15', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => bcadd($owed, '1', 2)]]])->assertSessionHasErrors('allocations');
        $this->actingAs($admin)->post('/sales/receipts', ['contact_id' => $invoice->contact_id, 'receipt_date' => '2026-03-15', 'reference' => 'Cash', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => $owed]]])->assertSessionHasNoErrors();
        $receipt = Receipt::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('to_deposit', $receipt->status);
        $this->assertSame('0.00', $invoice->fresh()->balance());
        $this->assertSame('0.00', $this->balance('11250'));
        $this->assertSame($owed, $this->balance('11120'));
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/credit", ['note_date' => '2026-03-16', 'reason' => 'x', 'lines' => [['invoice_line_id' => $line->id, 'quantity' => '1']]])->assertSessionHasErrors('lines'); // nothing owed

        $this->actingAs($admin)->post("/sales/receipts/{$receipt->id}/deposit", ['bank_account' => '11110', 'deposit_date' => '2026-03-16'])->assertSessionHasErrors('bank_account');
        $this->actingAs($admin)->post("/sales/receipts/{$receipt->id}/deposit", ['bank_account' => '11130', 'deposit_date' => '2026-03-16'])->assertSessionHasNoErrors();
        $this->assertSame('deposited', $receipt->fresh()->status);
        $this->assertSame('0.00', $this->balance('11120'));
        $this->assertSame($owed, $this->balance('11130'));
        $this->actingAs($admin)->post("/sales/receipts/{$receipt->id}/deposit", ['bank_account' => '11130', 'deposit_date' => '2026-03-16'])->assertSessionHasErrors('bank_account');
    }

    public function test_a_bank_method_goes_straight_to_the_bank_and_aging_buckets_by_due_date(): void
    {
        [$company, $admin, $order] = $this->deliveredOrder(['accounting']);
        $method = PaymentMethod::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Bank transfer', 'direction' => 'receive', 'account_code' => '11130', 'is_active' => true]);
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12']);
        $invoice = SalesInvoice::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/post");
        $invoice->update(['due_date' => '2026-03-01']);

        $this->actingAs($admin)->get('/sales/aging?as_of=2026-03-21')->assertInertia(fn ($p) => $p->where('report.totals.d1_30', (string) $invoice->total)->where('report.rows.0.customer', 'Mabini Grocers'));
        $this->actingAs($admin)->get('/sales/aging?as_of=2026-02-20')->assertInertia(fn ($p) => $p->where('report.totals.current', (string) $invoice->total));
        $this->actingAs($admin)->get('/sales/aging?as_of=2026-07-01')->assertInertia(fn ($p) => $p->where('report.totals.over_90', (string) $invoice->total));

        $half = bcdiv((string) $invoice->total, '2', 2);
        $this->actingAs($admin)->post('/sales/receipts', ['contact_id' => $invoice->contact_id, 'receipt_date' => '2026-03-15', 'payment_method_id' => $method->id, 'allocations' => [['invoice_id' => $invoice->id, 'amount' => $half]]])->assertSessionHasNoErrors();
        $this->assertSame('banked', Receipt::withoutGlobalScopes()->value('status'));
        $this->assertSame($half, $this->balance('11130'));
        $this->actingAs($admin)->get('/sales/aging?as_of=2026-03-21')->assertInertia(fn ($p) => $p->where('report.totals.d1_30', bcsub((string) $invoice->total, $half, 2)));
    }

    public function test_a_draft_can_be_discarded_and_partial_delivery_limits_invoicing(): void
    {
        [, $admin, $order] = $this->deliveredOrder([], '10');
        $line = $order->lines()->firstOrFail();
        $line->update(['delivered_quantity' => '4']); // only 4 of 10 delivered
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('4.0000', (string) $invoice->lines()->value('quantity'));
        $this->assertSame('0.00', $invoice->paid_amount);
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasErrors('sales_order_id');

        $this->actingAs($admin)->delete("/sales/invoices/{$invoice->id}")->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [SalesInvoice::withoutGlobalScopes()->whereNull('deleted_at')->count(), SalesInvoice::withoutGlobalScopes()->count()]); // archived, not erased
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12'])->assertSessionHasNoErrors(); // back to invoiceable
    }

    public function test_receivables_work_without_accounting_and_need_permission(): void
    {
        [$company, $admin, $order] = $this->deliveredOrder([]);
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-12']);
        $invoice = SalesInvoice::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/post")->assertSessionHasNoErrors();
        $this->assertNull($invoice->fresh()->journal_number);
        $this->actingAs($admin)->post('/sales/receipts', ['contact_id' => $invoice->contact_id, 'receipt_date' => '2026-03-15', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => (string) $invoice->total]]])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $invoice->fresh()->balance());
        $this->actingAs($admin)->get('/sales/invoices')->assertOk();
        $this->actingAs($admin)->get('/sales/credit-notes')->assertOk();
        $this->actingAs($admin)->get('/sales/receipts')->assertOk();

        $viewer = $this->userWithPermissions($company, ['sales.orders.view']);
        $this->actingAs($viewer)->get('/sales/invoices')->assertForbidden();
        $this->actingAs($viewer)->post("/sales/invoices/{$invoice->id}/post")->assertForbidden();
    }
}
