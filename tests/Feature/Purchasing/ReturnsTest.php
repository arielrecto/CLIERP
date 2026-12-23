<?php

namespace Tests\Feature\Purchasing;

use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\VendorReturn;
use App\Modules\Purchasing\Services\InvoiceService;
use App\Modules\Purchasing\Services\ReceivingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class ReturnsTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    private function setUpStack(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing', 'inventory', 'accounting');
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company);
        $po = $this->approvedOrder($company, $admin, $product); // 10 sacks at 1,000 + 12% VAT
        app(ReceivingService::class)->receive($company, $po, [['line_id' => $po->lines->first()->id, 'received' => '10', 'accepted' => '10']], CarbonImmutable::parse('2026-03-12'), null, null, $admin);

        return [$company, $admin, $product, $po->fresh(), $this->mainWarehouse($company)];
    }

    private function bal($company, string $code): string
    {
        return app(LedgerReport::class)->balance($company, $code);
    }

    private function requestReturn($admin, PurchaseOrder $po, string $qty, array $over = [])
    {
        return $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/returns", $over + ['date' => '2026-03-20', 'reason' => 'Torn sacks', 'lines' => [['line_id' => $po->lines->first()->id, 'quantity' => $qty]]]);
    }

    public function test_returning_goods_that_were_not_yet_invoiced_comes_out_of_stock_and_the_receipt_accrual(): void
    {
        [$company, $admin, , $po] = $this->setUpStack();
        $this->assertSame(['10000.00', '10000.00'], [$this->bal($company, '11510'), $this->bal($company, '21290')]);

        $this->requestReturn($admin, $po, '4')->assertRedirect()->assertSessionHasNoErrors();
        $ret = VendorReturn::firstOrFail();
        $this->assertSame(['RTV-2026-0001', 'pending', '4000.00', '480.00'], [$ret->number, $ret->status, (string) $ret->amount, (string) $ret->vat]);
        $this->assertSame('10000.00', $this->bal($company, '11510'), 'nothing moves until it is approved');

        $this->actingAs($admin)->get("/purchasing/returns/{$ret->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('purchasing/VendorReturn')->where('vendorReturn.number', $ret->number)->where('vendorReturn.status', 'pending')->has('vendorReturn.lines', 1));
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/approve")->assertRedirect()->assertSessionHasNoErrors();
        $ret->refresh();
        $line = $po->lines()->first();
        $this->assertSame(['approved', null], [$ret->status, $ret->debit_memo_number], 'nothing was billed, so no debit memo');
        $this->assertSame(['6.0000', '4.0000'], [(string) $line->accepted_quantity, (string) $line->returned_quantity]);
        $this->assertSame('6.0000', (string) StockBalance::withoutGlobalScopes()->firstOrFail()->quantity);
        $this->assertSame(['6000.00', '6000.00'], [$this->bal($company, '11510'), $this->bal($company, '21290')]);
        $this->assertSame('partially_received', $po->fresh()->status, 'the returned quantity is due again');
    }

    public function test_returning_billed_goods_reverses_the_invoice_with_a_debit_memo(): void
    {
        [$company, $admin, , $po] = $this->setUpStack();
        app(InvoiceService::class)->record($company, $po, 'INV-1', CarbonImmutable::parse('2026-03-15'), [['line_id' => $po->lines->first()->id, 'quantity' => '10', 'unit_price' => '1000']], '1', $admin);
        $this->assertSame(['0.00', '1200.00', '11100.00', '100.00'], [$this->bal($company, '21290'), $this->bal($company, '12110'), $this->bal($company, '21210'), $this->bal($company, '21340')]);

        $this->requestReturn($admin, $po->fresh(), '3')->assertSessionHasNoErrors();
        $ret = VendorReturn::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/approve")->assertSessionHasNoErrors();

        $ret->refresh();
        $this->assertSame('DM-2026-0001', $ret->debit_memo_number);
        $this->assertNotNull($ret->journal_number);
        // 3 of 10 sacks went back: AP down by 3,000 + 360 VAT − 30 EWT, VAT and EWT reversed pro rata, inventory down 3,000.
        $this->assertSame(['7770.00', '840.00', '70.00', '7000.00', '0.00'], [
            $this->bal($company, '21210'), $this->bal($company, '12110'), $this->bal($company, '21340'), $this->bal($company, '11510'), $this->bal($company, '21290'),
        ]);
        $line = $po->lines()->first();
        $this->assertSame(['7.0000', '7.0000'], [(string) $line->accepted_quantity, (string) $line->invoiced_quantity], 'billed and accepted stay in step');
    }

    public function test_a_return_is_limited_to_what_was_accepted_and_cannot_be_approved_twice(): void
    {
        [, $admin, , $po] = $this->setUpStack();

        $this->requestReturn($admin, $po, '11')->assertSessionHasErrors('lines');
        $this->requestReturn($admin, $po, '0')->assertSessionHasErrors('lines');
        $this->requestReturn($admin, $po, '2', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(0, VendorReturn::count());

        $this->requestReturn($admin, $po, '2');
        $ret = VendorReturn::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/approve")->assertSessionHasErrors('return');
        $this->requestReturn($admin, $po->fresh(), '9')->assertSessionHasErrors('lines'); // only 8 left
    }

    public function test_goods_already_sold_cannot_be_returned_and_nothing_is_half_done(): void
    {
        [$company, $admin, $product, $po, $warehouse] = $this->setUpStack();
        app(StockLedger::class)->issue($company, $product, $warehouse, '8', CarbonImmutable::parse('2026-03-14'), 'SALE'); // only 2 left on hand

        $this->requestReturn($admin, $po, '5')->assertSessionHasNoErrors();
        $ret = VendorReturn::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/approve")->assertSessionHasErrors('return');

        $this->assertSame('pending', $ret->fresh()->status);
        $this->assertSame('10.0000', (string) $po->lines()->first()->accepted_quantity, 'the rollback left the order untouched');
        $this->assertSame('2.0000', (string) StockBalance::withoutGlobalScopes()->firstOrFail()->quantity);
    }

    public function test_a_return_needs_received_goods_and_a_separate_approver(): void
    {
        [$company, $admin, $product, $po] = $this->setUpStack();
        $draft = $this->approvedOrder($company, $admin, $product);
        $this->requestReturn($admin, $draft, '1')->assertSessionHasErrors('lines'); // nothing received on it

        $buyer = $this->userWithRole($company, 'Purchasing');
        $this->requestReturn($buyer, $po, '1')->assertSessionHasNoErrors();
        $ret = VendorReturn::firstOrFail();
        $this->actingAs($buyer)->post("/purchasing/returns/{$ret->id}/approve")->assertForbidden();

        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/reject", ['note' => 'Keep them'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $ret->fresh()->status);
        $this->actingAs($admin)->get('/purchasing/returns')->assertInertia(fn (Assert $p) => $p->component('purchasing/Returns')->has('returns.data', 1)->has('returnable', 1));
    }

    public function test_returns_work_without_inventory_or_accounting(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing');
        $admin = $this->userWithRole($company);
        $po = $this->approvedOrder($company, $admin, $this->makeProduct($company));
        app(ReceivingService::class)->receive($company, $po, [['line_id' => $po->lines->first()->id, 'received' => '10', 'accepted' => '10']], CarbonImmutable::parse('2026-03-12'), null, null, $admin);
        app(InvoiceService::class)->record($company, $po, 'INV-1', CarbonImmutable::parse('2026-03-15'), [['line_id' => $po->lines->first()->id, 'quantity' => '10', 'unit_price' => '1000']], '0', $admin);

        $this->requestReturn($admin, $po->fresh(), '2')->assertSessionHasNoErrors();
        $ret = VendorReturn::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/returns/{$ret->id}/approve")->assertSessionHasNoErrors();
        $ret->refresh();
        $this->assertSame(['approved', 'DM-2026-0001', null], [$ret->status, $ret->debit_memo_number, $ret->journal_number]);
    }
}
