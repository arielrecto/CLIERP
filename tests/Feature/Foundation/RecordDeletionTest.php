<?php

namespace Tests\Feature\Foundation;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Employees\Models\Department;
use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesPurchases;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

/** The ⋮ menu's own choices: Delete archives (and Deleted records restores), Reset to draft / Reopen undoes a step. */
class RecordDeletionTest extends TestCase
{
    use InteractsWithFoundation, MakesPurchases, MakesStock, RefreshDatabase;

    public function test_an_unused_record_is_archived_and_a_used_one_stays(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'purchasing');
        $admin = $this->userWithRole($company);
        $vendor = $this->makeVendor($company);
        $spare = $this->makeVendor($company, 'Spare Supply');
        $rice = $this->makeProduct($company, 'RICE-25');
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $rice->id, 'quantity' => 1, 'unit_price' => 10]]])->assertSessionHasNoErrors();

        // On an order: both the vendor and the product are needed, and the trial delete leaves them untouched.
        $this->getJson("/foundation/records/contact/{$vendor->id}/deletion")->assertJson(['allowed' => false])->assertJsonPath('reason', fn ($r) => str_contains($r, 'used on other records'));
        $this->getJson("/foundation/records/product/{$rice->id}/deletion")->assertJson(['allowed' => false]);
        $this->delete("/foundation/records/contact/{$vendor->id}")->assertSessionHasErrors('delete');
        $this->assertNotNull(Contact::find($vendor->id));

        $this->getJson("/foundation/records/contact/{$spare->id}/deletion")->assertExactJson(['allowed' => true, 'reason' => null]);
        $this->delete("/foundation/records/contact/{$spare->id}")->assertRedirect('/contacts');
        $this->assertNull(Contact::find($spare->id));
        $this->assertNotNull(Contact::withTrashed()->find($spare->id)?->deleted_at);
        $this->get('/contacts')->assertDontSee('Spare Supply');
        $this->assertSame(1, Product::count());
    }

    public function test_some_records_never_go_and_others_need_permission(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->getJson("/foundation/records/company/{$company->id}/deletion")->assertJson(['allowed' => false, 'reason' => 'A company cannot be deleted. Switch off its modules or users instead.']);
        $this->delete("/foundation/records/company/{$company->id}")->assertSessionHasErrors('delete');
        $this->getJson('/foundation/records/nothing/1/deletion')->assertNotFound();

        $contact = $this->makeVendor($company);
        $viewer = $this->userWithPermissions($company, ['contacts.contacts.view']);
        $this->actingAs($viewer)->getJson("/foundation/records/contact/{$contact->id}/deletion")->assertJson(['allowed' => false, 'reason' => 'You do not have permission to delete this.']);
        $this->delete("/foundation/records/contact/{$contact->id}")->assertForbidden();
    }

    public function test_a_deleted_record_is_listed_and_restored(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $spare = $this->makeVendor($company, 'Spare Supply');
        $this->actingAs($admin)->delete("/foundation/records/contact/{$spare->id}")->assertRedirect('/contacts');

        $this->get('/foundation/deleted')->assertInertia(fn ($p) => $p->component('foundation/DeletedRecords')
            ->where('records.0.name', 'Spare Supply')->where('records.0.kind', 'Contact')->where('records.0.by', $admin->name)->where('records.0.restore', null));
        $this->post("/foundation/deleted/contact/{$spare->id}/restore")->assertRedirect('/contacts');
        $this->assertNotNull(Contact::find($spare->id));
        $this->get('/foundation/deleted')->assertInertia(fn ($p) => $p->has('records', 0));
        $this->post("/foundation/deleted/contact/{$spare->id}/restore")->assertNotFound(); // not deleted any more
    }

    public function test_purchase_documents_go_back_to_draft_until_something_happened_downstream(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'inventory', 'purchasing');
        $admin = $this->userWithRole($company);
        $vendor = $this->makeVendor($company);
        $rice = $this->makeProduct($company, 'RICE-25');

        // A submitted order comes back to draft; the reopen is in its history.
        $this->actingAs($admin)->post('/purchasing/orders', ['vendor_id' => $vendor->id, 'order_date' => '2026-03-10', 'lines' => [['product_id' => $rice->id, 'quantity' => 1, 'unit_price' => 10]]]);
        $po = PurchaseOrder::firstOrFail();
        $this->getJson("/foundation/records/purchase_order/{$po->id}/reopening")->assertJson(['option' => null]); // already a draft
        $this->post("/purchasing/orders/{$po->id}/submit");
        $this->getJson("/foundation/records/purchase_order/{$po->id}/reopening")->assertJson(['option' => ['label' => 'Reset to draft', 'allowed' => true]]);
        $this->post("/foundation/records/purchase_order/{$po->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame('draft', $po->fresh()->status);

        // Once goods are received, it stays.
        $received = $this->approvedOrder($company, $admin, $rice, $vendor);
        $this->post("/purchasing/orders/{$received->id}/receipts", ['date' => '2026-03-12', 'lines' => [['line_id' => $received->lines->first()->id, 'received' => 1, 'accepted' => 1]]])->assertSessionHasNoErrors();
        $this->getJson("/foundation/records/purchase_order/{$received->id}/reopening")->assertJson(['option' => ['allowed' => false]]);
        $this->post("/foundation/records/purchase_order/{$received->id}/reopen")->assertSessionHasErrors('reopen');

        // An awarded RFQ reopens once its order is cancelled: quotes count again and the requisition is approved again.
        $this->post('/purchasing/requisitions', ['department' => 'Store', 'lines' => [['product_id' => $rice->id, 'quantity' => 4, 'unit_price' => 50]]]);
        $pr = Requisition::latest('id')->firstOrFail();
        $this->post("/purchasing/requisitions/{$pr->id}/submit");
        $this->post("/purchasing/requisitions/{$pr->id}/approve");
        $this->post('/purchasing/rfqs', ['requisition_id' => $pr->id, 'reply_by' => now()->addWeek()->toDateString(), 'vendor_ids' => [$vendor->id]])->assertSessionHasNoErrors();
        $rfq = Rfq::with('lines', 'quotations')->latest('id')->firstOrFail();
        $q = $rfq->quotations->first();
        $this->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q->id}", ['prices' => [$rfq->lines->first()->id => 45], 'tax_rate' => 12]);
        $this->post("/purchasing/rfqs/{$rfq->id}/quotations/{$q->id}/award")->assertSessionHasNoErrors();
        $awarded = PurchaseOrder::latest('id')->firstOrFail();
        $this->getJson("/foundation/records/rfq/{$rfq->id}/reopening")->assertJson(['option' => ['label' => 'Reopen', 'allowed' => false]]);
        $this->getJson("/foundation/records/requisition/{$pr->id}/reopening")->assertJson(['option' => ['allowed' => false]]);
        $this->post("/purchasing/orders/{$awarded->id}/cancel")->assertSessionHasNoErrors();
        $this->post("/foundation/records/rfq/{$rfq->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(['open', null, 'received', 'approved'], [$rfq->fresh()->status, $rfq->fresh()->purchase_order_id, $q->fresh()->status, $pr->fresh()->status]);
    }

    public function test_sales_documents_go_back_to_draft(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'sales');
        $admin = $this->userWithRole($company);
        $customer = $this->makeVendor($company, 'Barangay Coop', ['is_customer' => true]);
        $product = $this->makeProduct($company, 'SERVICE', ['is_stocked' => false, 'list_price' => '100']);

        $this->actingAs($admin)->post('/sales/quotations', ['contact_id' => $customer->id, 'quote_date' => now()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(), 'lines' => [['product_id' => $product->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $quote = Quotation::query()->latest('id')->firstOrFail();
        $this->post("/sales/quotations/{$quote->id}/send");
        $this->post("/sales/quotations/{$quote->id}/decline");
        $this->post("/foundation/records/quotation/{$quote->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame('draft', $quote->fresh()->status);

        $this->post('/sales/orders', ['contact_id' => $customer->id, 'order_date' => now()->toDateString(), 'lines' => [['product_id' => $product->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $order = SalesOrder::query()->latest('id')->firstOrFail();
        $this->post("/sales/orders/{$order->id}/cancel")->assertSessionHasNoErrors();
        $this->post("/foundation/records/sales_order/{$order->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(['draft', null], [$order->fresh()->status, $order->fresh()->approved_by]);
    }

    public function test_with_employees_on_a_requisition_picks_one_of_its_departments(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'employees', 'purchasing');
        $admin = $this->userWithRole($company);
        $rice = $this->makeProduct($company, 'RICE-25');
        $store = Department::create(['company_id' => $company->id, 'name' => 'Store', 'is_active' => true]);
        Department::create(['company_id' => $company->id, 'name' => 'Closed shop', 'is_active' => false]);
        $line = [['product_id' => $rice->id, 'quantity' => 1, 'unit_price' => 10]];

        $this->actingAs($admin)->get('/purchasing/requisitions/create')->assertInertia(fn ($p) => $p->where('departments', [['id' => $store->id, 'name' => 'Store']]));
        $this->post('/purchasing/requisitions', ['department' => 'Typed in', 'lines' => $line])->assertSessionHasErrors('department_id');
        $this->post('/purchasing/requisitions', ['department_id' => $store->id, 'lines' => $line])->assertSessionHasNoErrors();
        $pr = Requisition::latest('id')->firstOrFail();
        $this->assertSame([$store->id, 'Store'], [$pr->department_id, $pr->department]);

        // Changing it logs one line, though both the link and the name kept beside it change.
        $buying = Department::create(['company_id' => $company->id, 'name' => 'Buying', 'is_active' => true]);
        $this->put("/purchasing/requisitions/{$pr->id}", ['department_id' => $buying->id])->assertSessionHasNoErrors();
        $log = ActivityLog::where('event', 'record.changed')->where('subject_id', $pr->id)->latest('id')->firstOrFail();
        $this->assertSame([['label' => 'department', 'from' => 'Store', 'to' => 'Buying']], $log->changeList());

        // The department in use stays in Employees; the one it left can go.
        $this->getJson("/foundation/records/department/{$store->id}/deletion")->assertJson(['allowed' => true]);
        $this->getJson("/foundation/records/department/{$buying->id}/deletion")->assertJson(['allowed' => false, 'reason' => 'Purchase requisitions are filed under this department.']);
    }
}
