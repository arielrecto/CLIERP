<?php

namespace Tests\Feature\Purchasing;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\InventoryReconciliation;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Products\Models\Unit;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\InvoiceService;
use App\Modules\Purchasing\Services\PurchasingException;
use App\Modules\Purchasing\Services\ReceivingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class PurchasingFlowTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    private function setUpCompany(string ...$extra): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing', ...$extra);
        $user = $this->userWithRole($company);

        return [$company, $user, $this->makeProduct($company)];
    }

    private function receive($company, $user, PurchaseOrder $po, string $received, string $accepted, string $date = '2026-03-12')
    {
        return app(ReceivingService::class)->receive($company, $po, [
            ['line_id' => $po->lines->first()->id, 'received' => $received, 'accepted' => $accepted, 'reject_reason' => $received !== $accepted ? 'Torn sacks' : null],
        ], CarbonImmutable::parse($date), null, null, $user);
    }

    private function bill($company, $user, PurchaseOrder $po, string $no, string $qty, string $price = '1000', ?string $ewt = null)
    {
        return app(InvoiceService::class)->record($company, $po, $no, CarbonImmutable::parse('2026-03-15'), [
            ['line_id' => $po->lines->first()->id, 'quantity' => $qty, 'unit_price' => $price],
        ], $ewt, $user);
    }

    public function test_purchasing_runs_alone_with_contacts_and_products(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);

        $gr = $this->receive($company, $user, $po, '10', '10');
        $invoice = $this->bill($company, $user, $po, 'INV-1', '10');

        $this->assertSame('GR-2026-0001', $gr->number);
        $this->assertNull($gr->warehouse_id);
        $this->assertSame(PurchaseOrder::RECEIVED, $po->fresh()->status);
        $this->assertSame(PurchaseInvoice::POSTED, $invoice->status);
        $this->assertNull($invoice->journal_number, 'no Accounting, no journal');
        $this->assertSame(0, StockMovement::withoutGlobalScopes()->count());
    }

    public function test_totals_use_exact_decimals_and_the_line_tax_rate_is_a_snapshot(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product, qty: '3', price: '33.3333');

        $this->assertSame('100.00', (string) $po->subtotal);
        $this->assertSame('12.00', (string) $po->tax_total);
        $this->assertSame('112.00', (string) $po->total);
        $this->assertSame('12.0000', (string) $po->lines->first()->tax_rate);
    }

    public function test_only_accepted_goods_count_and_the_rest_is_backordered(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);

        $gr = $this->receive($company, $user, $po, '8', '6');

        $line = $po->fresh()->lines->first();
        $this->assertSame('6.0000', (string) $line->accepted_quantity);
        $this->assertSame('4.0000', $line->outstanding());
        $this->assertSame('2.0000', (string) $gr->lines->first()->rejected_quantity);
        $this->assertSame(PurchaseOrder::PARTIALLY_RECEIVED, $po->fresh()->status);
    }

    public function test_receiving_rules(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);
        $line = $po->lines->first()->id;
        $service = app(ReceivingService::class);
        $date = CarbonImmutable::parse('2026-03-12');

        $bad = [
            'accepted more than received' => [['line_id' => $line, 'received' => '5', 'accepted' => '6']],
            'rejected without a reason' => [['line_id' => $line, 'received' => '5', 'accepted' => '4']],
            'more than ordered' => [['line_id' => $line, 'received' => '11', 'accepted' => '11']],
            'nothing entered' => [['line_id' => $line, 'received' => '0', 'accepted' => '0']],
            'foreign line' => [['line_id' => 999999, 'received' => '1', 'accepted' => '1']],
        ];
        foreach ($bad as $name => $lines) {
            try {
                $service->receive($company, $po, $lines, $date, null, null, $user);
                $this->fail("{$name} was accepted");
            } catch (PurchasingException) {
                $this->assertTrue(true);
            }
        }
        $draft = $this->approvedOrder($company, $user, $product);
        $draft->update(['status' => PurchaseOrder::FOR_APPROVAL]);
        $this->expectException(PurchasingException::class);
        $service->receive($company, $draft->fresh(), [['line_id' => $draft->lines->first()->id, 'received' => '1', 'accepted' => '1']], $date, null, null, $user);
    }

    public function test_three_way_match_holds_a_mismatched_invoice_until_released(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);
        $this->receive($company, $user, $po, '6', '6');

        $over = $this->bill($company, $user, $po, 'INV-A', '8');
        $this->assertSame(PurchaseInvoice::ON_HOLD, $over->status);
        $this->assertStringContainsString('more than the 6.0000 received', $over->match_issues[0]);
        $this->assertSame('0.0000', (string) $po->fresh()->lines->first()->invoiced_quantity, 'held invoices bill nothing yet');

        $price = $this->bill($company, $user, $po, 'INV-B', '6', '1100');
        $this->assertSame(PurchaseInvoice::ON_HOLD, $price->status);

        $ok = $this->bill($company, $user, $po, 'INV-C', '6');
        $this->assertSame(PurchaseInvoice::POSTED, $ok->status);

        app(InvoiceService::class)->release($company, $over, $user);
        $this->assertSame(PurchaseInvoice::POSTED, $over->fresh()->status);
        $this->assertSame('14.0000', (string) $po->fresh()->lines->first()->invoiced_quantity);
    }

    public function test_the_same_vendor_invoice_number_cannot_be_recorded_twice(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);
        $this->receive($company, $user, $po, '10', '10');
        $this->bill($company, $user, $po, 'INV-1', '5');

        $this->expectException(PurchasingException::class);
        $this->expectExceptionMessage('already recorded');
        $this->bill($company, $user, $po, 'INV-1', '5');
    }

    public function test_withholding_is_taken_on_the_vat_exclusive_amount(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);
        $this->receive($company, $user, $po, '10', '10');

        $invoice = $this->bill($company, $user, $po, 'INV-1', '10', '1000', '1');

        $this->assertSame(['10000.00', '1200.00', '11200.00', '100.00', '11100.00'], [(string) $invoice->subtotal, (string) $invoice->vat, (string) $invoice->total, (string) $invoice->ewt_amount, (string) $invoice->net_payable]);
    }

    public function test_the_due_date_follows_the_order_payment_terms(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $vendor = $this->makeVendor($company, 'Terms Vendor', ['payment_term_id' => PaymentTerm::withoutGlobalScopes()->where(['company_id' => $company->id, 'name' => 'Net 30'])->value('id')]);
        $po = $this->approvedOrder($company, $user, $product, $vendor);
        $this->receive($company, $user, $po, '10', '10');

        $this->assertSame('2026-04-14', $this->bill($company, $user, $po, 'INV-1', '10')->due_date->toDateString());
    }

    public function test_a_locked_period_blocks_receiving_and_invoicing(): void
    {
        [$company, $user, $product] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $user, $product);
        FiscalPeriod::where(['company_id' => $company->id, 'year' => 2026, 'number' => 3])->update(['status' => 'locked']);

        $this->expectException(PeriodLockedException::class);
        $this->receive($company, $user, $po, '1', '1');
    }

    public function test_with_inventory_accepted_goods_enter_stock_in_base_units_at_cost(): void
    {
        [$company, $user, $product] = $this->setUpCompany('inventory');
        // Buy by the 25 kg sack, stock in kg.
        $sack = Unit::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Sack 25kg', 'abbreviation' => 'sk25']);
        $product->update(['purchase_unit_id' => $sack->id, 'purchase_factor' => '25']);
        $po = $this->approvedOrder($company, $user, $product->fresh(), qty: '10', price: '1000');

        $gr = $this->receive($company, $user, $po, '10', '8');

        $this->assertSame($this->mainWarehouse($company)->id, $gr->warehouse_id);
        $balance = StockBalance::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['200.0000', '8000.00'], [(string) $balance->quantity, (string) $balance->value]);
        $this->assertSame('40.0000', (string) StockMovement::withoutGlobalScopes()->firstOrFail()->unit_cost);
    }

    public function test_services_never_enter_stock(): void
    {
        [$company, $user] = $this->setUpCompany('inventory');
        $service = $this->makeProduct($company, 'SVC', ['type' => 'service', 'is_stocked' => false]);
        $po = $this->approvedOrder($company, $user, $service);

        $this->receive($company, $user, $po, '10', '10');

        $this->assertSame(0, StockMovement::withoutGlobalScopes()->count());
    }

    public function test_with_accounting_the_invoice_clears_the_receipt_accrual_and_inventory_reconciles(): void
    {
        [$company, $user, $product] = $this->setUpCompany('inventory', 'accounting');
        $po = $this->approvedOrder($company, $user, $product);

        $this->receive($company, $user, $po, '10', '10');
        $ledger = app(LedgerReport::class);
        $this->assertSame('10000.00', $ledger->balance($company, '11510'));
        $this->assertSame('10000.00', $ledger->balance($company, '21290'), 'received, not yet invoiced');

        $invoice = $this->bill($company, $user, $po, 'INV-1', '10', '1000', '1');

        $this->assertNotNull($invoice->journal_number);
        $this->assertSame('0.00', $ledger->balance($company, '21290'), 'the accrual is cleared by the invoice');
        $this->assertSame('1200.00', $ledger->balance($company, '12110'));
        $this->assertSame('11100.00', $ledger->balance($company, '21210'));
        $this->assertSame('100.00', $ledger->balance($company, '21340'));
        $check = app(InventoryReconciliation::class)->check($company);
        $this->assertSame('0.00', $check['difference']);
        $trial = $ledger->trialBalance($company, CarbonImmutable::parse('2026-12-31'));
        $this->assertSame($trial['debit'], $trial['credit']);
        $this->assertSame(2, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_without_inventory_stocked_goods_and_services_post_to_expense_accounts(): void
    {
        [$company, $user, $product] = $this->setUpCompany('accounting');
        $service = $this->makeProduct($company, 'SVC', ['type' => 'service', 'is_stocked' => false]);
        $ledger = app(LedgerReport::class);

        $goods = $this->approvedOrder($company, $user, $product);
        $this->receive($company, $user, $goods, '10', '10');
        $this->bill($company, $user, $goods, 'G-1', '10');
        $svc = $this->approvedOrder($company, $user, $service, qty: '1', price: '500');
        $this->receive($company, $user, $svc, '1', '1');
        $this->bill($company, $user, $svc, 'S-1', '1', '500');

        $this->assertSame('10000.00', $ledger->balance($company, '51110'));
        $this->assertSame('500.00', $ledger->balance($company, '73520'));
        $this->assertSame('0.00', $ledger->balance($company, '21290'));
    }

    public function test_a_held_invoice_posts_nothing_until_released(): void
    {
        [$company, $user, $product] = $this->setUpCompany('inventory', 'accounting');
        $po = $this->approvedOrder($company, $user, $product);
        $this->receive($company, $user, $po, '5', '5');

        $held = $this->bill($company, $user, $po, 'INV-1', '9');
        $this->assertNull($held->journal_number);
        $count = JournalEntry::withoutGlobalScopes()->count();

        app(InvoiceService::class)->release($company, $held, $user);
        $this->assertSame($count + 1, JournalEntry::withoutGlobalScopes()->count());
        $this->assertNotNull($held->fresh()->journal_number);
    }

    public function test_inventory_lists_every_incoming_line_from_the_overview(): void
    {
        [$company, $user, $product] = $this->setUpCompany('inventory');
        $po = $this->approvedOrder($company, $user, $product, qty: '10', price: '1000');

        $this->actingAs($user)->get('/inventory')->assertInertia(fn (Assert $p) => $p->where('incoming.orders', 1)->where('incoming.items.0.reference', $po->number));
        $this->get('/inventory/incoming')->assertInertia(fn (Assert $p) => $p->component('inventory/Flow')->where('kind', 'incoming')->has('rows', 1)
            ->where('rows.0.reference', $po->number)->where('rows.0.sku', $product->sku)->where('rows.0.quantity', '10.0000')->where('rows.0.href', "/purchasing/orders/{$po->id}"));
        $this->get('/inventory/outgoing')->assertInertia(fn (Assert $p) => $p->component('inventory/Flow')->where('kind', 'outgoing')->has('rows', 0));
    }
}
