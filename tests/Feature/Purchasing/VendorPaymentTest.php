<?php

namespace Tests\Feature\Purchasing;

use App\Models\User;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\VendorPayment;
use App\Modules\Purchasing\Services\InvoiceService;
use App\Modules\Purchasing\Services\ReceivingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class VendorPaymentTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    /** @return array{0: Company, 1: User, 2: PurchaseInvoice} */
    private function invoice(string ...$extra): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing', ...$extra);
        $user = $this->userWithRole($company);
        $po = $this->approvedOrder($company, $user, $this->makeProduct($company));
        app(ReceivingService::class)->receive($company, $po, [['line_id' => $po->lines->first()->id, 'received' => '10', 'accepted' => '10', 'reject_reason' => null]], CarbonImmutable::parse('2026-03-12'), null, null, $user);
        $invoice = app(InvoiceService::class)->record($company, $po->fresh(), 'INV-1', CarbonImmutable::parse('2026-03-15'), [['line_id' => $po->lines->first()->id, 'quantity' => '10', 'unit_price' => '1000']], '1', $user);

        return [$company, $user, $invoice];
    }

    public function test_partial_then_full_payment_clears_payables_and_cash(): void
    {
        [$company, $user, $invoice] = $this->invoice('accounting');
        $this->assertSame('11100.00', $invoice->balance());
        $method = PaymentMethod::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Bank transfer', 'direction' => 'both', 'account_code' => '11130', 'is_active' => true]);
        $pay = fn (string $amount, array $extra = []) => $this->actingAs($user)->post('/purchasing/payments', $extra + [
            'vendor_id' => $invoice->vendor_id, 'payment_date' => '2026-03-20', 'payment_method_id' => $method->id, 'allocations' => [['invoice_id' => $invoice->id, 'amount' => $amount]],
        ]);

        $pay('11100.01')->assertSessionHasErrors('allocations'); // more than payable
        $pay('0')->assertSessionHasErrors('allocations'); // nothing entered
        $pay('5000')->assertSessionHasNoErrors();
        $this->assertSame('6100.00', $invoice->fresh()->balance());
        $this->assertSame('CV-2026-0001', VendorPayment::withoutGlobalScopes()->value('number'));
        $ledger = app(LedgerReport::class);
        $this->assertSame('6100.00', $ledger->balance($company, '21210'));

        $pay('6100')->assertSessionHasNoErrors();
        $this->assertSame('0.00', $invoice->fresh()->balance());
        $this->assertSame('0.00', $ledger->balance($company, '21210'));
        $pay('1')->assertSessionHasErrors('allocations'); // settled

        $this->actingAs($user)->get('/purchasing/payments')->assertOk();
        $this->actingAs($user)->get('/purchasing/aging')->assertOk();
    }

    public function test_held_invoices_cannot_be_paid_and_aging_buckets_by_due_date(): void
    {
        [, $user, $invoice] = $this->invoice();
        $invoice->update(['due_date' => '2026-03-01']);
        $this->actingAs($user)->get('/purchasing/aging?as_of=2026-03-21')->assertInertia(fn ($p) => $p->where('report.totals.d1_30', '11100.00')->where('report.rows.0.vendor', 'NutriRice Mills'));
        $this->actingAs($user)->get('/purchasing/aging?as_of=2026-02-01')->assertInertia(fn ($p) => $p->where('report.totals.current', '11100.00'));

        $invoice->update(['status' => PurchaseInvoice::ON_HOLD]);
        $this->actingAs($user)->post('/purchasing/payments', ['vendor_id' => $invoice->vendor_id, 'payment_date' => '2026-03-20', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => '100']]])->assertSessionHasErrors('allocations');
        $this->assertSame(0, VendorPayment::withoutGlobalScopes()->count());
    }

    public function test_paying_works_without_accounting_and_needs_permission(): void
    {
        [$company, $user, $invoice] = $this->invoice();
        $this->actingAs($user)->post('/purchasing/payments', ['vendor_id' => $invoice->vendor_id, 'payment_date' => '2026-03-20', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => '11100']]])->assertSessionHasNoErrors();
        $this->assertNull(VendorPayment::withoutGlobalScopes()->value('journal_number'));
        $this->assertSame('0.00', $invoice->fresh()->balance());

        $viewer = $this->userWithPermissions($company, ['purchasing.orders.view']);
        $this->actingAs($viewer)->get('/purchasing/payments')->assertForbidden();
        $this->actingAs($viewer)->post('/purchasing/payments', [])->assertForbidden();
    }
}
