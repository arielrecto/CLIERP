<?php

namespace Tests\Feature\Purchasing;

use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Purchasing\Models\Agreement;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use App\Modules\Purchasing\Services\AgreementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class SourcingTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    private function setUpCompany(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing');

        return [$company, $this->userWithRole($company), $this->makeProduct($company), $this->makeVendor($company)];
    }

    private function agreement($admin, $vendor, $product, string $type, array $rule, string $base = '1450', array $over = []): Agreement
    {
        $this->actingAs($admin)->post('/purchasing/agreements', $over + [
            'vendor_id' => $vendor->id, 'product_id' => $product->id, 'type' => $type, 'base_price' => $base, 'rule' => $rule,
            'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addMonths(6)->toDateString(),
        ])->assertSessionHasNoErrors();

        return Agreement::latest('id')->firstOrFail();
    }

    public function test_agreement_types_price_a_quantity(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $svc = app(AgreementService::class);

        $volume = $this->agreement($admin, $vendor, $product, 'volume', ['min' => 100, 'pct' => 5]);
        $this->assertSame('1377.5000', $svc->price($volume, '100.0000')['unit_price']);
        $short = $svc->price($volume, '40.0000');
        $this->assertSame('1450.0000', $short['unit_price']);
        $this->assertStringContainsString('60 more', (string) $short['note']);

        $tiered = $this->agreement($admin, $vendor, $product, 'tiered', ['tiers' => [['min' => 300, 'price' => 1395], ['min' => 1, 'price' => 1450], ['min' => 100, 'price' => 1420]]]);
        $this->assertSame('1420.0000', $svc->price($tiered, '120.0000')['unit_price']);
        $this->assertSame('1395.0000', $svc->price($tiered, '300.0000')['unit_price']);

        $free = $this->agreement($admin, $vendor, $product, 'free_goods', ['buy' => 50, 'get' => 2]);
        $r = $svc->price($free, '120.0000');
        $this->assertSame('4.0000', $r['free_quantity']);
        $this->assertSame('5800.00', $r['saving']); // 4 free bags at 1,450
    }

    public function test_agreement_input_is_checked(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $base = ['vendor_id' => $vendor->id, 'product_id' => $product->id, 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31'];

        $this->actingAs($admin)->post('/purchasing/agreements', $base + ['type' => 'volume', 'base_price' => 100, 'rule' => ['min' => 10, 'pct' => 150]])->assertSessionHasErrors('type');
        $this->actingAs($admin)->post('/purchasing/agreements', $base + ['type' => 'fixed', 'rule' => ['price' => 90]])->assertSessionHasErrors('type'); // no normal price
        $this->actingAs($admin)->post('/purchasing/agreements', ['valid_to' => '2025-12-31'] + $base + ['type' => 'fixed', 'base_price' => 100, 'rule' => ['price' => 90]])->assertSessionHasErrors('type'); // ends before it starts
        $this->actingAs($admin)->post('/purchasing/agreements', $base + ['type' => 'tiered', 'base_price' => 100, 'rule' => ['tiers' => []]])->assertSessionHasErrors('type');
        $this->assertSame(0, Agreement::count());
    }

    public function test_a_blank_order_price_comes_from_the_best_agreement_in_force(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $this->agreement($admin, $vendor, $product, 'volume', ['min' => 10, 'pct' => 10], '1000');
        $this->agreement($admin, $vendor, $product, 'fixed', ['price' => 950], '1000');
        // An ended agreement is ignored even if it would be cheaper.
        $this->agreement($admin, $vendor, $product, 'fixed', ['price' => 500], '1000');
        $cheap = Agreement::latest('id')->firstOrFail();
        $this->actingAs($admin)->post("/purchasing/agreements/{$cheap->id}/toggle")->assertSessionHasNoErrors();

        $line = ['product_id' => $product->id, 'quantity' => 20, 'unit_price' => '', 'tax_rate' => 12];
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => now()->toDateString(), 'lines' => [$line]])->assertSessionHasNoErrors();
        $this->assertSame('900.0000', (string) PurchaseOrder::firstOrFail()->lines->first()->unit_price); // 10% off beats 950

        $other = $this->makeVendor($company, 'No Deal Inc');
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $other->id, 'order_date' => now()->toDateString(), 'lines' => [$line]])->assertSessionHasErrors('lines');
    }

    public function test_agreement_state_and_the_price_check_endpoint(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $soon = $this->agreement($admin, $vendor, $product, 'fixed', ['price' => 90], '100', ['valid_to' => now()->addDays(10)->toDateString()]);
        $this->assertSame('expiring', app(AgreementService::class)->state($soon));

        $this->actingAs($admin)->get("/purchasing/agreements/{$soon->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('purchasing/Agreement')->where('agreement.number', $soon->number)->where('agreement.state', 'expiring'));
        $this->put("/purchasing/agreements/{$soon->id}", ['valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addMonths(3)->toDateString(), 'notes' => 'Renewed'])->assertSessionHasNoErrors();
        $this->assertSame('active', app(AgreementService::class)->state($soon->fresh()));
        $this->put("/purchasing/agreements/{$soon->id}", ['valid_from' => '2026-06-01', 'valid_to' => '2026-01-01'])->assertSessionHasErrors('valid_to');
        $this->put("/purchasing/agreements/{$soon->id}", ['valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addDays(10)->toDateString()])->assertSessionHasNoErrors();
        $this->actingAs($admin)->getJson("/purchasing/agreements/{$soon->id}/check?quantity=5")->assertOk()->assertJsonPath('unit_price', '90.0000')->assertJsonPath('total', '450.00');
        $this->actingAs($admin)->get('/purchasing/agreements')->assertInertia(fn (Assert $p) => $p->component('purchasing/Agreements')->where('kpis.in_force', 1)->where('kpis.expiring', 1));
    }

    public function test_an_rfq_is_compared_and_awarded_to_a_draft_order(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $second = $this->makeVendor($company, 'Agri Supply');
        $third = $this->makeVendor($company, 'Golden Grain');

        $this->actingAs($admin)->post('/purchasing/requisitions', ['department' => 'Warehouse', 'lines' => [['product_id' => $product->id, 'quantity' => 200, 'unit_price' => 1400]]])->assertSessionHasNoErrors();
        $pr = Requisition::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/submit");
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/approve")->assertSessionHasNoErrors();

        $this->actingAs($admin)->post('/purchasing/rfqs', ['requisition_id' => $pr->id, 'reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id, $second->id, $third->id]])->assertSessionHasNoErrors();
        $rfq = Rfq::with('lines', 'quotations')->firstOrFail();
        $this->assertSame(3, $rfq->quotations->count());
        $lineId = $rfq->lines->first()->id;
        $q = fn ($v) => $rfq->quotations->firstWhere('vendor_id', $v->id);

        // Awarding something that has no prices yet is refused.
        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q($vendor)->id}/award")->assertSessionHasErrors('award');
        // Every line needs a price.
        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q($vendor)->id}", ['prices' => []])->assertSessionHasErrors('prices');

        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q($vendor)->id}", ['prices' => [$lineId => 1395], 'lead_time_days' => 3, 'tax_rate' => 12])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q($second)->id}", ['prices' => [$lineId => 1380], 'lead_time_days' => 10, 'tax_rate' => 0])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/purchasing/rfqs')->assertInertia(fn (Assert $p) => $p->component('purchasing/Rfqs')
            ->where('rfqs.data.0.quotations.1.total', '276000.00')->where('rfqs.data.0.quotations.1.lowest', true)->where('rfqs.data.0.quotations.0.lowest', false));

        $this->get("/purchasing/rfqs/{$rfq->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('purchasing/Rfq')->where('rfq.number', $rfq->number)->has('rfq.quotations', 3)->where('rfq.quotations.1.lowest', true)->where('rfq.order', null));
        // Until one is approved, the items are priced from the lowest quotation.
        $this->get("/purchasing/rfqs/{$rfq->id}")->assertInertia(fn (Assert $p) => $p->where('rfq.priced_by', 'Agri Supply')
            ->where('rfq.lines.0.unit_price', '1380.0000')->where('rfq.lines.0.tax_rate', '0.0000')->where('rfq.lines.0.amount', '276000.00'));
        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => now()->addWeeks(2)->toDateString(), 'notes' => 'Extended'])->assertSessionHasNoErrors();
        $this->assertSame('Extended', $rfq->fresh()->notes);

        // The lowest price is not forced: award the first (faster, VAT-registered) vendor.
        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q($vendor)->id}/award")->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();
        $this->assertSame(['draft', $vendor->id, '1395.0000', $pr->id], [$po->status, $po->vendor_id, (string) $po->lines->first()->unit_price, $po->requisition_id]);
        $this->assertSame('awarded', $rfq->fresh()->status);
        $this->get("/purchasing/rfqs/{$rfq->id}")->assertInertia(fn (Assert $p) => $p->where('rfq.priced_by', $vendor->name)
            ->where('rfq.lines.0.unit_price', '1395.0000')->where('rfq.lines.0.amount', '279000.00')->where('rfq.lines.0.tax', '33480.00'));
        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => now()->addWeeks(3)->toDateString()])->assertSessionHasErrors('status'); // no longer open
        // The vendor who quoted and lost is declined; the one who never answered stays invited, so it never counts as a quote.
        $this->assertSame(['awarded', 'declined', 'invited'], [$q($vendor)->fresh()->status, $q($second)->fresh()->status, $q($third)->fresh()->status]);
        $this->get("/purchasing/rfqs/{$rfq->id}")->assertInertia(fn (Assert $p) => $p->where('rfq.quotations.2.lowest', false)->where('rfq.quotations.2.total', null));
        // The RFQ's history names the order it became, not its id.
        $change = collect(ActivityLog::where('event', 'record.changed')->where('subject_id', $rfq->id)->get()->map->changeList()->flatten(1))->firstWhere('label', 'purchase order');
        $this->assertSame($po->number, $change['to'] ?? null);
        $this->assertSame('converted', $pr->fresh()->status);

        // The trail reads Requisition → RFQ → Purchase order → Bill on every page of the chain.
        $this->get("/purchasing/orders/{$po->id}")->assertInertia(fn (Assert $p) => $p
            ->where('order.trail.0.docs.0.number', $pr->number)->where('order.trail.1.docs.0.number', $rfq->number)
            ->where('order.trail.2.docs.0.number', $po->number)->has('order.trail.3.docs', 0));
        $this->get("/purchasing/rfqs/{$rfq->id}")->assertInertia(fn (Assert $p) => $p->where('rfq.trail.2.docs.0.href', "/purchasing/orders/{$po->id}"));
        $this->get("/purchasing/requisitions/{$pr->id}")->assertInertia(fn (Assert $p) => $p->where('requisition.trail.1.docs.0.number', $rfq->number)->where('requisition.trail.2.docs.0.number', $po->number));

        // A closed RFQ takes no more quotations.
        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q($third)->id}", ['prices' => [$lineId => 1]])->assertSessionHasErrors('prices');
    }

    public function test_each_vendor_quotation_opens_on_its_own_sheet(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $this->actingAs($admin)->post('/purchasing/rfqs', ['reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $product->id, 'quantity' => 10]]])->assertSessionHasNoErrors();
        $rfq = Rfq::with('lines', 'quotations')->firstOrFail();
        $q = $rfq->quotations->first();
        $url = "/purchasing/rfqs/{$rfq->id}/quotations/{$q->id}";

        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('purchasing/VendorQuotation')
            ->where('quotation.status', 'invited')->where('quotation.lines.0.unit_price', null)->where('rfq.trail.0.key', 'rfq'));
        $this->actingAs($admin)->post($url, ['prices' => [$rfq->lines->first()->id => 52.5], 'tax_rate' => 12, 'lead_time_days' => 4])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $p) => $p->where('quotation.status', 'received')->where('quotation.lines.0.unit_price', '52.5000')->where('quotation.lead_time_days', 4));

        // A quotation is reached only through its own RFQ.
        $this->actingAs($admin)->post('/purchasing/rfqs', ['reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $product->id, 'quantity' => 1]]]);
        $other = Rfq::latest('id')->firstOrFail();
        $this->actingAs($admin)->get("/purchasing/rfqs/{$other->id}/quotations/{$q->id}")->assertNotFound();
    }

    public function test_an_rfq_needs_vendors_and_an_approved_requisition(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $body = ['reply_by' => now()->addWeek()->toDateString(), 'lines' => [['product_id' => $product->id, 'quantity' => 5]]];

        $this->actingAs($admin)->post('/purchasing/rfqs', $body + ['vendor_ids' => []])->assertSessionHasErrors('vendor_ids');
        $this->actingAs($admin)->post('/purchasing/rfqs', $body + ['vendor_ids' => [9999]])->assertSessionHasErrors('vendor_ids');
        $this->actingAs($admin)->post('/purchasing/requisitions', ['department' => 'X', 'lines' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1]]]);
        $this->actingAs($admin)->post('/purchasing/rfqs', ['requisition_id' => Requisition::firstOrFail()->id, 'reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id]])->assertSessionHasErrors('vendor_ids'); // still a draft

        $this->actingAs($admin)->post('/purchasing/rfqs', $body + ['vendor_ids' => [$vendor->id]])->assertRedirect()->assertSessionHasNoErrors();
        $rfq = Rfq::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/rfqs/{$rfq->id}/close")->assertSessionHasNoErrors();
        $this->assertSame('closed', $rfq->fresh()->status);
    }

    public function test_vendors_and_performance_pages_report_real_activity(): void
    {
        [$company, $admin, $product, $vendor] = $this->setUpCompany();
        $po = $this->approvedOrder($company, $admin, $product, $vendor);
        $po->update(['expected_date' => '2026-03-20']);
        $line = $po->lines->first()->id;
        $this->actingAs($admin)->post("/purchasing/orders/{$po->id}/receipts", ['date' => now()->toDateString(), 'lines' => [['line_id' => $line, 'received' => 10, 'accepted' => 8, 'reject_reason' => 'wet']]])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/purchasing/vendors')->assertInertia(fn (Assert $p) => $p->component('purchasing/Vendors')
            ->where('totals.active', 1)->where('vendors.0.open_orders', 1));
        // Received today, after the 2026-03-20 expected date: late, and 8 of 10 accepted.
        $this->actingAs($admin)->get('/purchasing/performance')->assertInertia(fn (Assert $p) => $p->component('purchasing/Performance')
            ->where('scores.0.on_time', 0)->where('scores.0.quality', 80));
    }

    public function test_the_new_tabs_respect_permissions(): void
    {
        [$company] = $this->setUpCompany();
        $viewer = $this->userWithPermissions($company, ['purchasing.orders.view']);

        $this->actingAs($viewer)->get('/purchasing/agreements')->assertForbidden();
        $this->actingAs($viewer)->get('/purchasing/rfqs')->assertForbidden();
        $this->actingAs($viewer)->post('/purchasing/rfqs', [])->assertForbidden();
        $this->actingAs($viewer)->get('/purchasing/vendors')->assertForbidden();
        $this->actingAs($viewer)->get('/purchasing/performance')->assertForbidden();
    }

    public function test_a_requisition_link_is_optional_and_its_items_stay_editable(): void
    {
        [, $admin, $product, $vendor] = $this->setUpCompany();
        $this->actingAs($admin)->post('/purchasing/requisitions', ['department' => 'Warehouse', 'lines' => [['product_id' => $product->id, 'quantity' => 200, 'unit_price' => 1400]]]);
        $pr = Requisition::firstOrFail();
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/submit");
        $this->actingAs($admin)->post("/purchasing/requisitions/{$pr->id}/approve");

        // The new sheet offers the requisition with its items, to copy in.
        $this->get('/purchasing/rfqs/create')->assertInertia(fn (Assert $p) => $p->where('requisitions.0.id', $pr->id)->where('requisitions.0.lines.0.quantity', '200.0000'));
        // Linked, but the buyer asks for less than the requisition said: what was sent wins, the link stays.
        $this->post('/purchasing/rfqs', ['requisition_id' => $pr->id, 'reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $product->id, 'quantity' => 150]]])->assertSessionHasNoErrors();
        $rfq = Rfq::with('lines')->firstOrFail();
        $this->assertSame([$pr->id, '150.0000'], [$rfq->requisition_id, (string) $rfq->lines->first()->quantity]);
        // No requisition at all is fine too.
        $this->post('/purchasing/rfqs', ['reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $product->id, 'quantity' => 5]]])->assertSessionHasNoErrors();
        $this->assertNull(Rfq::latest('id')->firstOrFail()->requisition_id);
    }

    public function test_an_rfq_can_be_prefilled_from_a_shopping_list_link(): void
    {
        [, $admin, $product] = $this->setUpCompany();

        $this->actingAs($admin)->get("/purchasing/rfqs/create?items={$product->id}:170,9999:5,abc:1,{$product->id}x:2")->assertInertia(fn (Assert $p) => $p
            ->component('purchasing/Rfq')->has('prefill', 1)->where('prefill.0.product_id', $product->id)->where('prefill.0.quantity', '170'));
        $this->actingAs($admin)->get('/purchasing/rfqs/create')->assertInertia(fn (Assert $p) => $p->has('prefill', 0));
    }
}
