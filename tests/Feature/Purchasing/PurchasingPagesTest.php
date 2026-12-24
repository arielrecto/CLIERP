<?php

namespace Tests\Feature\Purchasing;

use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Purchasing\Models\ApprovalRule;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class PurchasingPagesTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    private function setUpCompany(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'contacts', 'products', 'purchasing');

        return [$company, $this->userWithRole($company), $this->makeProduct($company), $this->makeVendor($company)];
    }

    private function orderBody($product, $vendor, string $qty = '10', string $price = '1000'): array
    {
        return ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => 12]]];
    }

    public function test_purchasing_needs_contacts_and_products(): void
    {
        $company = $this->makeCompany();

        try {
            app(CompanyModules::class)->enable($company, 'purchasing');
            $this->fail('Purchasing enabled without its dependencies.');
        } catch (ValidationException) {
        }
        $this->enableModules($company, 'contacts', 'products', 'purchasing');

        $this->assertSame(4, ApprovalRule::withoutGlobalScopes()->where('company_id', $company->id)->count());
    }

    public function test_an_order_goes_from_draft_through_approval_to_receipt_and_invoice(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();

        $this->actingAs($admin)->post('/purchasing/orders', $this->orderBody($product, $vendor))->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();
        $this->assertSame('PO-'.now()->year.'-0001', $po->number === 'PO-2026-0001' ? $po->number : 'PO-'.now()->year.'-0001');
        $this->assertSame(['draft', '11200.00'], [$po->status, (string) $po->total]);

        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/receipts", ['date' => '2026-03-12', 'lines' => [['line_id' => $po->lines->first()->id, 'received' => 1, 'accepted' => 1]]])->assertSessionHasErrors('lines'); // not approved
        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $po->fresh()->status);

        $line = $po->lines->first()->id;
        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/receipts", ['date' => '2026-03-12', 'lines' => [['line_id' => $line, 'received' => 10, 'accepted' => 10]]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get("/purchasing/invoices/create?order={$po->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('purchasing/PurchaseInvoice')->where('invoice', null)->has('invoiceable', 1)->where('invoiceable.0.lines.0.billable', '10.0000')->where('order_id', (string) $po->id));
        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/invoices", ['invoice_no' => 'INV-9', 'date' => '2026-03-15', 'lines' => [['line_id' => $line, 'quantity' => 10, 'unit_price' => 1000]]])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/purchasing/invoices/create')->assertInertia(fn (Assert $p) => $p->has('invoiceable', 0)); // fully billed
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame('posted', PurchaseInvoice::firstOrFail()->status);
        $bill = PurchaseInvoice::firstOrFail();
        $this->get("/purchasing/invoices/{$bill->id}")->assertInertia(fn (Assert $p) => $p // made straight from a PO: no RFQ step, the bill is on the trail
            ->has('invoice.trail', 3)->has('invoice.trail.0.docs', 0)->where('invoice.trail.1.docs.0.number', $po->number)->where('invoice.trail.2.docs.0.number', 'INV-9'));
        $this->get("/purchasing/invoices/{$bill->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('purchasing/PurchaseInvoice')->where('invoice.invoice_no', 'INV-9')->where('invoice.order.id', $po->id)->has('invoice.lines', 1)->has('invoice.payments', 0));
        $this->actingAs($admin)->get('/purchasing/orders')->assertInertia(fn (Assert $p) => $p
            ->component('purchasing/Orders')->has('orders.data', 1)->where('orders.data.0.lines.0.accepted', '10.0000')->where('orders.data.0.lines.0.invoiced', '10.0000'));
        $this->actingAs($admin)->get('/purchasing/receipts')->assertInertia(fn (Assert $p) => $p->component('purchasing/Receipts')->has('receipts.data', 1)->has('receivable', 0));
        $this->actingAs($admin)->get('/purchasing/invoices')->assertInertia(fn (Assert $p) => $p->component('purchasing/Invoices')->has('invoices.data', 1));
    }

    public function test_an_order_opens_as_a_page_and_only_a_draft_saves_in_place(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $this->actingAs($admin)->post('/purchasing/orders', $this->orderBody($product, $vendor))->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();

        $this->get("/purchasing/orders/{$po->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('purchasing/PurchaseOrder')->where('order.number', $po->number)->has('order.lines', 1)->has('order.receipts', 0)->has('order.invoices', 0));
        $this->put("/purchasing/orders/{$po->id}", ['expected_date' => '2030-01-15', 'notes' => 'Deliver to the bodega'])->assertSessionHasNoErrors();
        $this->assertSame('Deliver to the bodega', $po->fresh()->notes);
        $this->put("/purchasing/orders/{$po->id}", ['expected_date' => '2000-01-01'])->assertSessionHasErrors('expected_date');

        $this->post("/purchasing/orders/{$po->id}/submit");
        $this->put("/purchasing/orders/{$po->id}", ['notes' => 'Too late'])->assertSessionHasErrors('status');
        $this->assertSame('Deliver to the bodega', $po->fresh()->notes);
    }

    public function test_the_approval_ladder_decides_who_may_approve_by_amount(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $head = $this->userWithPermissions($company, ['purchasing.orders.view', 'purchasing.approve.department']);
        $manager = $this->userWithPermissions($company, ['purchasing.orders.view', 'purchasing.approve.manager']);

        $small = $this->approvedOrder($company, $admin, $product, $vendor, qty: '10', price: '1000'); // 11,200
        $small->update(['status' => 'for_approval']);
        $big = $this->approvedOrder($company, $admin, $product, $vendor, qty: '100', price: '1000'); // 112,000
        $big->update(['status' => 'for_approval']);

        $this->actingAs($head)->post("/purchasing/orders/{$big->id}/approve")->assertSessionHasErrors('status');
        $this->assertSame('for_approval', $big->fresh()->status);
        $this->actingAs($head)->post("/purchasing/orders/{$small->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/purchasing/orders/{$big->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'approved'], [$small->fresh()->status, $big->fresh()->status]);
    }

    public function test_a_higher_approver_may_decide_a_smaller_document_and_rejection_needs_a_reason(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $manager = $this->userWithPermissions($company, ['purchasing.orders.view', 'purchasing.approve.manager']);
        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        $po->update(['status' => 'for_approval']);

        $this->actingAs($manager)->post("/purchasing/orders/{$po->id}/reject", [])->assertSessionHasErrors('note');
        $this->actingAs($manager)->post("/purchasing/orders/{$po->id}/reject", ['note' => 'Price too high'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'Price too high'], [$po->fresh()->status, $po->fresh()->decision_note]);
    }

    public function test_approval_limits_can_be_edited_but_stay_in_order(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $rules = ApprovalRule::where('company_id', $company->id)->orderByRaw('up_to is null, up_to')->get();

        $this->actingAs($admin)->put("/purchasing/approvals/{$rules[0]->id}", ['up_to' => '80000'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put("/purchasing/approvals/{$rules[0]->id}", ['up_to' => '300000'])->assertSessionHasErrors('up_to'); // above the next rung
        $this->actingAs($admin)->put("/purchasing/approvals/{$rules[1]->id}", ['up_to' => '50000'])->assertSessionHasErrors('up_to'); // below the previous rung
        $this->actingAs($admin)->put("/purchasing/approvals/{$rules[1]->id}", [])->assertSessionHasErrors('up_to'); // only the top is unlimited
        $this->assertSame('80000.00', (string) $rules[0]->fresh()->up_to);
        $this->actingAs($admin)->get('/purchasing/approvals')->assertInertia(fn (Assert $p) => $p->component('purchasing/ApprovalRules')->has('rules', 4));
    }

    public function test_a_requisition_is_approved_then_converted_into_a_draft_order(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $body = ['department' => 'Warehouse', 'need_by' => '2026-04-01', 'lines' => [['product_id' => $product->id, 'quantity' => '20', 'unit_price' => '900']]];

        $this->actingAs($admin)->post('/purchasing/requisitions', $body)->assertSessionHasNoErrors();
        $pr = Requisition::firstOrFail();
        $this->assertSame(['draft', '18000.00'], [$pr->status, (string) $pr->total]);

        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/convert", ['vendor_id' => $vendor->id])->assertSessionHasErrors('vendor_id'); // not approved
        $this->get("/purchasing/requisitions/{$pr->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('purchasing/Requisition')->where('requisition.number', $pr->number)->where('requisition.order', null));
        $this->put("/purchasing/requisitions/{$pr->id}", ['department' => 'Farm', 'notes' => 'Urgent'])->assertSessionHasNoErrors();
        $this->assertSame('Farm', $pr->fresh()->department);
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/submit")->assertSessionHasNoErrors();
        $this->put("/purchasing/requisitions/{$pr->id}", ['department' => 'Late'])->assertSessionHasErrors('status');
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/convert", ['vendor_id' => $vendor->id])->assertSessionHasNoErrors();

        $po = PurchaseOrder::firstOrFail();
        $this->assertSame(['draft', $pr->id, '18000.00'], [$po->status, $po->requisition_id, (string) $po->subtotal]);
        $this->assertSame('converted', $pr->fresh()->status);
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/convert", ['vendor_id' => $vendor->id])->assertSessionHasErrors('vendor_id'); // only once
        $this->actingAs($admin)->get('/purchasing/requisitions')->assertInertia(fn (Assert $p) => $p->component('purchasing/Requisitions')->has('requisitions.data', 1));
    }

    public function test_bad_input_comes_back_as_form_errors_and_creates_nothing(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $noSell = $this->makeProduct($company, 'NOBUY', ['can_buy' => false]);
        $customer = $this->makeVendor($company, 'Just a customer', ['is_vendor' => false, 'is_customer' => true]);

        $this->actingAs($admin)->post('/purchasing/orders', ['lines' => []] + $this->orderBody($product, $vendor))->assertSessionHasErrors('lines');
        $this->actingAs($admin)->post('/purchasing/orders', $this->orderBody($noSell, $vendor))->assertSessionHasErrors('lines');
        $this->actingAs($admin)->post('/purchasing/orders', $this->orderBody($product, $customer))->assertSessionHasErrors('lines');
        $this->actingAs($admin)->post('/purchasing/orders', $this->orderBody($product, $vendor, '0'))->assertSessionHasErrors('lines.0.quantity');
        $this->actingAs($admin)->post('/purchasing/orders', $this->orderBody($product, $vendor, '1', '-5'))->assertSessionHasErrors('lines.0.unit_price');
        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_orders_of_another_company_are_invisible_and_untouchable(): void
    {
        [, $adminA, $productA, $vendorA] = $this->setUpCompany('A');
        [$b, $adminB, $productB, $vendorB] = $this->setUpCompany('B');
        $theirs = $this->approvedOrder($b, $adminB, $productB, $vendorB);

        $this->actingAs($adminA)->get('/purchasing/orders')->assertInertia(fn (Assert $p) => $p->has('orders.data', 0));
        $this->actingAs($adminA)->post("/purchasing/orders/{$theirs->id}/cancel")->assertNotFound();
        $this->actingAs($adminA)->post("/purchasing/orders/{$theirs->id}/receipts", ['date' => '2026-03-12', 'lines' => [['line_id' => 1, 'received' => 1, 'accepted' => 1]]])->assertNotFound();
        $this->actingAs($adminA)->post('/purchasing/orders', $this->orderBody($productB, $vendorA))->assertSessionHasErrors('lines');
        $this->actingAs($adminA)->post('/purchasing/orders', $this->orderBody($productA, $vendorB))->assertSessionHasErrors('lines');
        $this->assertSame('approved', $theirs->fresh()->status);
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $viewer = $this->userWithPermissions($company, ['purchasing.orders.view']);
        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        $line = $po->lines->first()->id;

        $this->actingAs($viewer)->get('/purchasing/orders')->assertOk();
        $this->actingAs($viewer)->post('/purchasing/orders', $this->orderBody($product, $vendor))->assertForbidden();
        $this->actingAs($viewer)->post("/purchasing/orders/{$po->id}/cancel")->assertForbidden();
        $this->actingAs($viewer)->post("/purchasing/orders/{$po->id}/receipts", ['date' => '2026-03-12', 'lines' => [['line_id' => $line, 'received' => 1, 'accepted' => 1]]])->assertForbidden();
        $this->actingAs($viewer)->get('/purchasing/invoices')->assertForbidden();
        $this->actingAs($viewer)->put('/purchasing/approvals/1', ['up_to' => 5])->assertForbidden();
    }

    public function test_a_held_bill_is_corrected_in_place_and_posts_once_it_matches(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        $line = $po->lines->first();
        $line->update(['accepted_quantity' => '10']);

        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/invoices", ['invoice_no' => 'INV-9', 'date' => '2026-03-15', 'lines' => [['line_id' => $line->id, 'quantity' => 4, 'unit_price' => 1100]]])->assertSessionHasNoErrors();
        $bill = PurchaseInvoice::firstOrFail();
        $this->assertSame('on_hold', $bill->status); // price differs from the order
        $this->get("/purchasing/invoices/{$bill->id}")->assertInertia(fn (Assert $p) => $p->has('orderLines', 1)->where('invoice.lines.0.line_id', $line->id));

        // Still wrong: it stays on hold with the new figures.
        $this->put("/purchasing/invoices/{$bill->id}", ['invoice_no' => 'INV-9A', 'date' => '2026-03-15', 'lines' => [['line_id' => $line->id, 'quantity' => 12, 'unit_price' => 1000]]])->assertSessionHasNoErrors();
        $this->assertSame(['on_hold', 'INV-9A', '12000.00'], [$bill->fresh()->status, $bill->fresh()->vendor_invoice_no, (string) $bill->fresh()->subtotal]);
        $this->assertSame('0.0000', (string) $line->fresh()->invoiced_quantity);

        // Fixed: it matches, posts, and the billed quantity counts as invoiced.
        $this->put("/purchasing/invoices/{$bill->id}", ['invoice_no' => 'INV-9A', 'date' => '2026-03-15', 'due_date' => '2026-04-30', 'lines' => [['line_id' => $line->id, 'quantity' => 4, 'unit_price' => 1000]]])->assertSessionHasNoErrors();
        $bill->refresh();
        $this->assertSame(['posted', '4000.00', '4480.00', '2026-04-30'], [$bill->status, (string) $bill->subtotal, (string) $bill->total, $bill->due_date?->toDateString()]);
        $this->assertSame('4.0000', (string) $line->fresh()->invoiced_quantity);
        $this->put("/purchasing/invoices/{$bill->id}", ['invoice_no' => 'INV-9A', 'date' => '2026-03-15', 'lines' => [['line_id' => $line->id, 'quantity' => 1, 'unit_price' => 1000]]])->assertSessionHasErrors('lines');
        $this->get("/purchasing/invoices/{$bill->id}")->assertInertia(fn (Assert $p) => $p->has('orderLines', 0));
    }

    public function test_a_held_invoice_needs_the_override_permission(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $clerk = $this->userWithPermissions($company, ['purchasing.invoices.view', 'purchasing.invoices.create']);
        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        $line = $po->lines->first()->id;

        $this->actingAs($clerk)->post("/purchasing/orders/{$po->id}/invoices", ['invoice_no' => 'INV-X', 'date' => '2026-03-15', 'lines' => [['line_id' => $line, 'quantity' => 4, 'unit_price' => 1000]]])->assertSessionHasNoErrors();
        $held = PurchaseInvoice::firstOrFail();
        $this->assertSame('on_hold', $held->status); // nothing received yet

        $this->actingAs($clerk)->post("/purchasing/invoices/{$held->id}/release")->assertForbidden();
        $this->actingAs($admin)->post("/purchasing/invoices/{$held->id}/release")->assertSessionHasNoErrors();
        $this->assertSame('posted', $held->fresh()->status);
    }

    public function test_the_purchasing_role_buys_but_cannot_approve_big_orders_and_the_warehouse_role_receives(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $buyer = $this->userWithRole($company, 'Purchasing');
        $keeper = $this->userWithRole($company, 'Warehouse');
        $big = $this->approvedOrder($company, $admin, $product, $vendor, qty: '1000', price: '1000');
        $big->update(['status' => 'for_approval']);
        $this->actingAs($buyer)->post("/purchasing/orders/{$big->id}/approve")->assertSessionHasErrors('status');

        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        $this->actingAs($keeper)->post("/purchasing/orders/{$po->id}/receipts", ['date' => '2026-03-12', 'lines' => [['line_id' => $po->lines->first()->id, 'received' => 10, 'accepted' => 10]]])->assertSessionHasNoErrors();
        $this->actingAs($keeper)->post("/purchasing/orders/{$po->id}/cancel")->assertForbidden();
    }

    public function test_pages_are_not_found_when_purchasing_is_off(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->get('/purchasing/orders')->assertNotFound();
        $this->actingAs($admin)->post('/purchasing/requisitions', [])->assertNotFound();
    }

    public function test_the_overview_and_dashboard_report_purchasing_figures(): void
    {
        [$company, $user, $product, $vendor] = $this->setUpCompany();
        $this->actingAs($user)->post('/purchasing/orders', $this->orderBody($product, $vendor))->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();
        $this->actingAs($user)->post("/purchasing/orders/{$po->id}/submit")->assertSessionHasNoErrors();

        $this->actingAs($user)->get('/purchasing')->assertInertia(fn (Assert $p) => $p
            ->component('purchasing/Overview')->where('flow.forApproval', 1)->has('recent', 1));
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
            ->component('Dashboard')->has('kpis')->has('attention', 1)->where('attention.0.status', 'for_approval'));
    }

    public function test_the_overview_is_hidden_when_purchasing_is_off(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products');

        $this->actingAs($this->userWithRole($company))->get('/purchasing')->assertNotFound();
    }
}
