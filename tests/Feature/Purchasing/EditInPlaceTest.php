<?php

namespace Tests\Feature\Purchasing;

use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Products\Models\Unit;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

/** A saved draft edits in place like a new one: header and item lines, logged in its history. */
class EditInPlaceTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    private function world(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing');

        return [$company, $this->userWithRole($company), $this->makeProduct($company, 'RICE-25'), $this->makeProduct($company, 'CORN-50'), $this->makeVendor($company)];
    }

    public function test_a_draft_order_changes_vendor_and_lines_and_the_totals_follow(): void
    {
        [$company, $admin, $rice, $corn, $vendor] = $this->world();
        $other = $this->makeVendor($company, 'Agri Supply');
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $rice->id, 'quantity' => 10, 'unit_price' => 100, 'tax_rate' => 12]]])->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();

        $this->get("/purchasing/orders/{$po->id}")->assertInertia(fn (Assert $p) => $p->where('order.lines.0.product_id', $rice->id)->has('products', 2)->has('vendors', 2));
        $this->put("/purchasing/orders/{$po->id}", [
            'vendor_id' => $other->id, 'order_date' => '2026-03-11', 'notes' => 'Rush',
            'lines' => [['product_id' => $corn->id, 'quantity' => 5, 'unit_price' => 200, 'tax_rate' => 0], ['product_id' => $rice->id, 'quantity' => 2, 'unit_price' => 100, 'tax_rate' => 12]],
        ])->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame([$other->id, '2026-03-11', '1200.00', '24.00', '1224.00'], [$po->vendor_id, $po->order_date->toDateString(), $po->subtotal, $po->tax_total, $po->total]);
        $this->assertSame([$corn->id, $rice->id], $po->lines()->orderBy('id')->pluck('product_id')->all());
        $items = ActivityLog::where('event', 'record.changed')->where('subject_id', $po->id)->get()->firstWhere(fn ($l) => ($l->properties['changes'][0]['label'] ?? '') === 'items');
        $this->assertSame('RICE-25 × 10 box @ 100, VAT 12%', $items?->properties['changes'][0]['from']);
        $this->assertSame('CORN-50 × 5 box @ 200, VAT 0%; RICE-25 × 2 box @ 100, VAT 12%', $items?->properties['changes'][0]['to']);

        // Once submitted, nothing changes and no pick-lists are sent.
        $this->post("/purchasing/orders/{$po->id}/submit");
        $this->put("/purchasing/orders/{$po->id}", ['lines' => [['product_id' => $rice->id, 'quantity' => 1]]])->assertSessionHasErrors('lines');
        $this->get("/purchasing/orders/{$po->id}")->assertInertia(fn (Assert $p) => $p->missing('products'));
    }

    public function test_a_draft_requisition_changes_its_lines(): void
    {
        [, $admin, $rice, $corn] = $this->world();
        $this->actingAs($admin)->post('/purchasing/requisitions', ['department' => 'Store', 'lines' => [['product_id' => $rice->id, 'quantity' => 4, 'unit_price' => 50]]])->assertSessionHasNoErrors();
        $pr = Requisition::firstOrFail();
        $this->put("/purchasing/requisitions/{$pr->id}", ['department' => 'Store', 'lines' => [['product_id' => $corn->id, 'quantity' => 3, 'unit_price' => 70]]])->assertSessionHasNoErrors();
        $this->assertSame(['210.00', [$corn->id]], [$pr->fresh()->total, $pr->lines()->pluck('product_id')->all()]);
    }

    public function test_rfq_items_change_until_a_vendor_quotes_and_invites_can_change_while_open(): void
    {
        [$company, $admin, $rice, $corn, $vendor] = $this->world();
        $second = $this->makeVendor($company, 'Agri Supply');
        $this->actingAs($admin)->post('/purchasing/rfqs', ['reply_by' => '2026-12-31', 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $rice->id, 'quantity' => 10]]])->assertSessionHasNoErrors();
        $rfq = Rfq::firstOrFail();

        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => '2026-12-31', 'vendor_ids' => [$vendor->id, $second->id], 'lines' => [['product_id' => $corn->id, 'quantity' => 6]]])->assertSessionHasNoErrors();
        $rfq->refresh()->load('lines', 'quotations');
        $this->assertSame([[$corn->id], 2], [$rfq->lines->pluck('product_id')->all(), $rfq->quotations->count()]);

        $q = $rfq->quotations->firstWhere('vendor_id', $vendor->id);
        $this->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q->id}", ['prices' => [$rfq->lines->first()->id => 40], 'tax_rate' => 12])->assertSessionHasNoErrors();
        // Prices are tied to the lines now: the items hold, the same items pass, and a vendor who quoted stays.
        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => '2026-12-31', 'lines' => [['product_id' => $rice->id, 'quantity' => 1]]])->assertSessionHasErrors('lines');
        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => '2026-12-30', 'lines' => [['product_id' => $corn->id, 'quantity' => 6]]])->assertSessionHasNoErrors();
        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => '2026-12-30', 'vendor_ids' => [$second->id]])->assertSessionHasErrors('status');
        $this->put("/purchasing/rfqs/{$rfq->id}", ['reply_by' => '2026-12-30', 'vendor_ids' => [$vendor->id]])->assertSessionHasNoErrors();
        $this->assertSame([$vendor->id], $rfq->quotations()->pluck('vendor_id')->all());
    }

    public function test_drafts_nothing_came_before_can_be_deleted_and_the_rest_are_cancelled(): void
    {
        [$company, $admin, $rice, , $vendor] = $this->world();
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $rice->id, 'quantity' => 1, 'unit_price' => 10]]]);
        $po = PurchaseOrder::firstOrFail();
        $this->getJson("/foundation/records/purchase_order/{$po->id}/deletion")->assertJson(['allowed' => true]);
        $this->delete("/foundation/records/purchase_order/{$po->id}")->assertRedirect('/purchasing/orders');
        // Archived, not erased: gone from the lists, still on file with its lines and a history line.
        $this->assertSame([0, 1, 1], [PurchaseOrder::count(), PurchaseOrder::withTrashed()->count(), PurchaseOrder::withTrashed()->firstOrFail()->lines()->count()]);
        $this->assertSame('Deleted '.$po->number, ActivityLog::where('event', 'purchase_order.deleted')->value('description'));
        $this->get("/purchasing/orders/{$po->id}")->assertNotFound();

        // A submitted order is cancelled, not deleted.
        $this->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $rice->id, 'quantity' => 1, 'unit_price' => 10]]]);
        $po = PurchaseOrder::firstOrFail();
        $this->post("/purchasing/orders/{$po->id}/submit");
        $this->getJson("/foundation/records/purchase_order/{$po->id}/deletion")->assertJson(['allowed' => false]);
        $this->delete("/foundation/records/purchase_order/{$po->id}")->assertSessionHasErrors('delete');
        $this->assertSame(1, PurchaseOrder::count());

        $this->post('/purchasing/requisitions', ['department' => 'Store', 'lines' => [['product_id' => $rice->id, 'quantity' => 4, 'unit_price' => 50]]]);
        $pr = Requisition::firstOrFail();
        $this->delete("/foundation/records/requisition/{$pr->id}")->assertRedirect('/purchasing/requisitions');
        $this->assertSame(0, Requisition::count());

        // An RFQ goes while no vendor has quoted; after a quote it is closed instead.
        $this->post('/purchasing/rfqs', ['reply_by' => '2026-12-31', 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $rice->id, 'quantity' => 10]]]);
        $rfq = Rfq::firstOrFail();
        $this->delete("/foundation/records/rfq/{$rfq->id}")->assertRedirect('/purchasing/rfqs');
        $this->assertSame(0, Rfq::count());
        $this->post('/purchasing/rfqs', ['reply_by' => '2026-12-31', 'vendor_ids' => [$vendor->id], 'lines' => [['product_id' => $rice->id, 'quantity' => 10]]]);
        $rfq = Rfq::with('lines', 'quotations')->firstOrFail();
        $q = $rfq->quotations->first();
        $this->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q->id}", ['prices' => [$rfq->lines->first()->id => 40], 'tax_rate' => 12])->assertSessionHasNoErrors();
        $this->getJson("/foundation/records/rfq/{$rfq->id}/deletion")->assertJson(['allowed' => false]);
        $this->delete("/foundation/records/rfq/{$rfq->id}")->assertSessionHasErrors('delete');

        // The PO an RFQ award makes keeps its source: cancel, not delete.
        $this->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q->id}/award")->assertSessionHasNoErrors();
        $awarded = PurchaseOrder::latest('id')->firstOrFail();
        $this->delete("/foundation/records/purchase_order/{$awarded->id}")->assertSessionHasErrors('delete');
    }

    public function test_a_line_is_counted_in_the_unit_picked_from_the_products_units(): void
    {
        [$company, $admin, $rice, , $vendor] = $this->world();
        $sack = Unit::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Sack 25kg', 'abbreviation' => 'sk25']);
        $rice->update(['purchase_unit_id' => $sack->id, 'purchase_factor' => '25']);
        $base = $rice->base_unit_id;

        // No unit given: the line is bought in the product's purchase unit.
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $rice->id, 'quantity' => 2, 'unit_price' => 1000, 'tax_rate' => 12]]])->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();
        $line = $po->lines()->firstOrFail();
        $this->assertSame([$sack->id, '25.0000'], [$line->unit_id, (string) $line->factor]);

        // The page offers both units and shows the line's own.
        $this->get("/purchasing/orders/{$po->id}")->assertInertia(fn (Assert $p) => $p
            ->where('order.lines.0.unit_id', $sack->id)->where('order.lines.0.unit', 'sk25')
            ->where('products', fn ($products) => collect($products)->firstWhere('id', $rice->id)['units'] !== null && count(collect($products)->firstWhere('id', $rice->id)['units']) === 2));

        // Switching the line to the base unit changes its factor; a unit the product is not bought in is refused.
        $this->put("/purchasing/orders/{$po->id}", ['lines' => [['product_id' => $rice->id, 'quantity' => 50, 'unit_price' => 40, 'tax_rate' => 12, 'unit_id' => $base]]])->assertSessionHasNoErrors();
        $line = $po->lines()->firstOrFail();
        $this->assertSame([$base, '1.0000'], [$line->unit_id, (string) $line->factor]);
        $other = Unit::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Pallet', 'abbreviation' => 'plt']);
        $this->put("/purchasing/orders/{$po->id}", ['lines' => [['product_id' => $rice->id, 'quantity' => 1, 'unit_price' => 40, 'tax_rate' => 12, 'unit_id' => $other->id]]])->assertSessionHasErrors('lines');
    }
}
