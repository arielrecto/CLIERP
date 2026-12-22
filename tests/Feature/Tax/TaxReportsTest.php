<?php

namespace Tests\Feature\Tax;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Purchasing\Services\InvoiceService;
use App\Modules\Purchasing\Services\ReceivingService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Tax\Models\TaxFiling;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class TaxReportsTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    public function test_vat_return_lists_and_certificates_agree_with_the_ledger(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'inventory', 'accounting', 'tax', 'purchasing', 'sales');
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company, 'RICE-25', ['list_price' => '1000']);
        $main = $this->mainWarehouse($company);

        // Purchase: 10 sacks at 1,000 + 12% VAT, 1% withheld from a vendor with a TIN.
        $vendor = $this->makeVendor($company);
        $vendor->update(['tin' => '123-456-789-000', 'withholding_atc' => 'WC158']);
        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        app(ReceivingService::class)->receive($company, $po, [['line_id' => $po->lines->first()->id, 'received' => '10', 'accepted' => '10', 'reject_reason' => null]], CarbonImmutable::parse('2026-03-12'), $main->id, null, $admin);
        app(InvoiceService::class)->record($company, $po->fresh(), 'INV-1', CarbonImmutable::parse('2026-03-15'), [['line_id' => $po->lines->first()->id, 'quantity' => '10', 'unit_price' => '1000']], '1', $admin);

        // Sale: 4 sacks delivered and invoiced, then 1 credited.
        $customer = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Mabini Grocers', 'kind' => 'company', 'tin' => '987-654-321-000', 'is_customer' => true, 'is_active' => true, 'credit_limit' => 0]);
        $this->actingAs($admin)->post('/sales/orders', ['contact_id' => $customer->id, 'order_date' => '2026-03-20', 'warehouse_id' => $main->id, 'delivery_address' => 'Mabini', 'lines' => [['product_id' => $product->id, 'quantity' => '4']]])->assertSessionHasNoErrors();
        $order = SalesOrder::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($admin)->post("/sales/orders/{$order->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/sales/orders/{$order->id}/deliver")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/sales/invoices', ['sales_order_id' => $order->id, 'invoice_date' => '2026-03-25'])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/post")->assertSessionHasNoErrors();
        $line = $invoice->lines()->firstOrFail();
        $this->actingAs($admin)->post("/sales/invoices/{$invoice->id}/credit", ['note_date' => '2026-03-28', 'reason' => 'Torn', 'lines' => [['invoice_line_id' => $line->id, 'quantity' => '1']]])->assertSessionHasNoErrors();

        $q = '?from=2026-01-01&to=2026-03-31';
        // Output VAT: 4 × 1,000 × 12% = 480, less the credited 120 = 360. Input VAT 1,200.
        $this->actingAs($admin)->get("/tax/reports{$q}&tab=vat")->assertInertia(fn (Assert $p) => $p->component('tax/Reports')
            ->where('vat.output_vat', '360.00')->where('vat.input_vat', '1200.00')->where('vat.payable', '-840.00')->where('vat.agrees', true));
        $this->actingAs($admin)->get("/tax/reports{$q}&tab=sales")->assertInertia(fn (Assert $p) => $p->has('list.rows', 2)->where('list.vat', '360.00')->where('list.base', '3000.00')->where('list.rows.0.tin', '987-654-321-000'));
        $this->actingAs($admin)->get("/tax/reports{$q}&tab=purchases")->assertInertia(fn (Assert $p) => $p->has('list.rows', 1)->where('list.vat', '1200.00')->where('list.base', '10000.00'));
        $this->actingAs($admin)->get("/tax/reports{$q}&tab=2307")->assertInertia(fn (Assert $p) => $p->has('certificates', 1)->where('certificates.0.atc', 'WC158')->where('certificates.0.withheld', '100.00')->where('certificates.0.base', '10000.00'));
        // A period with nothing in it is empty, and still agrees.
        $this->actingAs($admin)->get('/tax/reports?tab=vat&from=2025-01-01&to=2025-03-31')->assertInertia(fn (Assert $p) => $p->where('vat.output_vat', '0.00')->where('vat.agrees', true));
    }

    public function test_tax_reports_work_without_sales_or_purchasing_and_need_permission(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting', 'tax');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->get('/tax/reports?tab=vat&from=2026-01-01&to=2026-03-31')->assertInertia(fn (Assert $p) => $p->where('vat.payable', '0.00')->where('vat.agrees', true));
        // A hand-posted journal that touches output VAT shows up as a difference to resolve.
        $this->actingAs($admin)->post('/accounting/journals', ['date' => '2026-02-01', 'memo' => 'Manual', 'lines' => [['account' => '11110', 'debit' => '112'], ['account' => '21350', 'credit' => '112']]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/tax/reports?tab=vat&from=2026-01-01&to=2026-03-31')->assertInertia(fn (Assert $p) => $p->where('vat.agrees', false)->where('vat.output_difference', '-112.00'));

        $viewer = $this->userWithPermissions($company, ['tax.codes.view']);
        $this->actingAs($viewer)->get('/tax/reports')->assertForbidden();
        $this->actingAs($viewer)->get('/tax/filings')->assertForbidden();
    }

    public function test_a_filing_moves_through_its_statuses_in_order(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting', 'tax');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->post('/tax/filings', ['form' => '9999', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31'])->assertSessionHasErrors('form');
        $this->actingAs($admin)->post('/tax/filings', ['form' => '2550Q', 'period_start' => '2026-01-01', 'period_end' => '2025-12-31'])->assertSessionHasErrors('period_end');
        $this->actingAs($admin)->post('/tax/filings', ['form' => '2550Q', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'due_date' => '2026-04-25'])->assertSessionHasNoErrors();
        $id = TaxFiling::withoutGlobalScopes()->value('id');
        $move = fn (string $to, array $extra = []) => $this->actingAs($admin)->post("/tax/filings/{$id}/move", ['status' => $to] + $extra);

        $move('filed')->assertSessionHasErrors('status'); // cannot skip
        $move('prepared')->assertSessionHasNoErrors();
        $move('reviewed')->assertSessionHasNoErrors();
        $move('filed')->assertSessionHasErrors('reference');
        $move('filed', ['reference' => 'BIR-123', 'amount' => '840.00'])->assertSessionHasNoErrors();
        $filing = TaxFiling::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['filed', 'BIR-123', '840.00'], [$filing->status, $filing->reference, (string) $filing->amount]);
        $move('draft')->assertSessionHasErrors('status');
        $move('paid')->assertSessionHasNoErrors();
        $move('amended')->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/tax/filings')->assertInertia(fn (Assert $p) => $p->has('filings', 1)->where('filings.0.status', 'amended')->where('filings.0.next', ['prepared']));
    }
}
