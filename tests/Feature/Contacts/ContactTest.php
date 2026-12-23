<?php

namespace Tests\Feature\Contacts;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\PaymentTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function admin(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'contacts');

        return [$company, $this->userWithRole($company)];
    }

    private function term(int $companyId, string $name = 'Net 30'): int
    {
        return PaymentTerm::withoutGlobalScopes()->where(['company_id' => $companyId, 'name' => $name])->value('id');
    }

    public function test_pages_are_not_found_until_the_module_is_enabled(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->get('/contacts')->assertNotFound();
        $this->enableModules($company, 'contacts');
        $this->actingAs($admin)->get('/contacts')->assertOk();
    }

    public function test_create_a_vendor_and_customer_with_defaults_and_addresses(): void
    {
        [$company, $admin] = $this->admin();

        $this->actingAs($admin)->post('/contacts', [
            'name' => 'Golden Grain Trading', 'kind' => 'company', 'tin' => '123-456-789-000', 'email' => 'sales@golden.test',
            'is_customer' => true, 'is_vendor' => true, 'credit_limit' => 50000, 'withholding_atc' => 'WC010',
            'payment_term_id' => $this->term($company->id),
            'addresses' => [
                ['type' => 'main', 'line1' => '1 Rizal St', 'city' => 'Naga', 'province' => 'Camarines Sur'],
                ['type' => 'delivery', 'line1' => 'Warehouse 5'],
            ],
        ])->assertSessionHasNoErrors();

        $c = Contact::with('addresses')->where('name', 'Golden Grain Trading')->firstOrFail();
        $this->assertTrue($c->is_customer && $c->is_vendor && ! $c->is_member);
        $this->assertSame('50000.00', $c->credit_limit);
        $this->assertCount(2, $c->addresses);
        $this->assertSame('Warehouse 5', $c->addressFor('delivery')->line1);
        $this->assertSame('1 Rizal St', $c->addressFor('invoice')->line1, 'invoice falls back to the main address');
    }

    public function test_a_person_without_an_address_uses_the_company_address(): void
    {
        [$company, $admin] = $this->admin();
        $this->actingAs($admin)->post('/contacts', ['name' => 'Acme Corp', 'kind' => 'company', 'addresses' => [['type' => 'main', 'line1' => 'Acme Tower']]]);
        $acme = Contact::where('name', 'Acme Corp')->firstOrFail();

        $this->actingAs($admin)->post('/contacts', ['name' => 'Juan Cruz', 'kind' => 'person', 'parent_id' => $acme->id])->assertSessionHasNoErrors();
        $juan = Contact::with('addresses', 'parent.addresses')->where('name', 'Juan Cruz')->firstOrFail();
        $this->assertSame('Acme Tower', $juan->addressFor('main')->line1);

        $this->actingAs($admin)->get('/contacts')->assertInertia(fn (Assert $p) => $p
            ->where('contacts.data', fn ($rows) => collect($rows)->firstWhere('name', 'Juan Cruz')['address_inherited'] === true));
    }

    public function test_parent_rules(): void
    {
        [$company, $admin] = $this->admin();
        $post = fn (array $d) => $this->actingAs($admin)->post('/contacts', $d);
        $post(['name' => 'Parent Co', 'kind' => 'company']);
        $person = $post(['name' => 'A Person', 'kind' => 'person']);
        $parent = Contact::where('name', 'Parent Co')->firstOrFail();
        $someone = Contact::where('name', 'A Person')->firstOrFail();

        $post(['name' => 'Sub Co', 'kind' => 'company', 'parent_id' => $parent->id])->assertSessionHasErrors('parent_id'); // companies are not sub-contacts
        $post(['name' => 'Kid', 'kind' => 'person', 'parent_id' => $someone->id])->assertSessionHasErrors('parent_id'); // parent must be a company
        $post(['name' => 'Real Kid', 'kind' => 'person', 'parent_id' => $parent->id])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put("/contacts/{$parent->id}", ['name' => 'Parent Co', 'kind' => 'person'])->assertSessionHasErrors('kind');
    }

    public function test_credit_limit_only_applies_to_customers(): void
    {
        [, $admin] = $this->admin();
        $this->actingAs($admin)->post('/contacts', ['name' => 'Vendor Only', 'kind' => 'company', 'is_vendor' => true, 'credit_limit' => 9999])->assertSessionHasNoErrors();

        $this->assertSame('0.00', Contact::where('name', 'Vendor Only')->value('credit_limit'));
    }

    public function test_validation(): void
    {
        [, $admin] = $this->admin();
        $post = fn (array $d) => $this->actingAs($admin)->post('/contacts', $d + ['kind' => 'company']);

        $post(['name' => ''])->assertSessionHasErrors('name');
        $post(['name' => 'X', 'tin' => '12'])->assertSessionHasErrors('tin');
        $post(['name' => 'X', 'withholding_atc' => 'ABC'])->assertSessionHasErrors('withholding_atc');
        $post(['name' => 'X', 'credit_limit' => -1, 'is_customer' => true])->assertSessionHasErrors('credit_limit');
        $post(['name' => 'X', 'addresses' => [['type' => 'main', 'line1' => 'a'], ['type' => 'main', 'line1' => 'b']]])->assertSessionHasErrors('addresses.0.type');
    }

    public function test_cannot_use_another_companys_terms_or_parents(): void
    {
        [$a, $adminA] = $this->admin('A');
        [$b, $adminB] = $this->admin('B');
        $this->actingAs($adminB)->post('/contacts', ['name' => 'B Parent', 'kind' => 'company']);
        $foreignParent = Contact::withoutGlobalScopes()->where('name', 'B Parent')->firstOrFail();

        $this->actingAs($adminA)->post('/contacts', ['name' => 'P', 'kind' => 'person', 'parent_id' => $foreignParent->id])->assertSessionHasErrors('parent_id');
        $this->actingAs($adminA)->post('/contacts', ['name' => 'Q', 'kind' => 'company', 'payment_term_id' => $this->term($b->id)])->assertSessionHasErrors('payment_term_id');
    }

    public function test_contacts_of_other_companies_are_invisible_and_uneditable(): void
    {
        [, $adminA] = $this->admin('A');
        [, $adminB] = $this->admin('B');
        $this->actingAs($adminB)->post('/contacts', ['name' => 'Secret Buyer', 'kind' => 'company']);
        $theirs = Contact::withoutGlobalScopes()->where('name', 'Secret Buyer')->firstOrFail();

        $this->actingAs($adminA)->get('/contacts?q=Secret')->assertInertia(fn (Assert $p) => $p->has('contacts.data', 0));
        $this->actingAs($adminA)->put("/contacts/{$theirs->id}", ['name' => 'Mine now', 'kind' => 'company'])->assertNotFound();
    }

    public function test_search_and_role_filter(): void
    {
        [, $admin] = $this->admin();
        foreach ([['Alpha Mart', 'is_customer'], ['Beta Supply', 'is_vendor'], ['Gamma Member', 'is_member']] as [$name, $flag]) {
            $this->actingAs($admin)->post('/contacts', ['name' => $name, 'kind' => 'company', $flag => true]);
        }

        $this->actingAs($admin)->get('/contacts?role=vendor')->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1)->where('contacts.data.0.name', 'Beta Supply'));
        $this->actingAs($admin)->get('/contacts?q=gamma')->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1)->where('contacts.data.0.name', 'Gamma Member'));
    }

    public function test_editing_replaces_addresses(): void
    {
        [, $admin] = $this->admin();
        $this->actingAs($admin)->post('/contacts', ['name' => 'Mover', 'kind' => 'company', 'addresses' => [['type' => 'main', 'line1' => 'Old']]]);
        $c = Contact::where('name', 'Mover')->firstOrFail();

        $this->actingAs($admin)->put("/contacts/{$c->id}", ['name' => 'Mover', 'kind' => 'company', 'addresses' => [['type' => 'invoice', 'line1' => 'New']]])->assertSessionHasNoErrors();

        $this->assertSame(['invoice'], $c->addresses()->pluck('type')->all());
    }

    public function test_read_only_user_cannot_create(): void
    {
        [$company] = $this->admin();
        $viewer = $this->userWithPermissions($company, ['contacts.contacts.view']);

        $this->actingAs($viewer)->get('/contacts')->assertOk();
        $this->actingAs($viewer)->post('/contacts', ['name' => 'X', 'kind' => 'company'])->assertForbidden();
    }

    public function test_a_contact_opens_as_a_page_that_saves_in_place(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $parent = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Mabini Grocers', 'kind' => 'company', 'is_customer' => true, 'is_active' => true, 'credit_limit' => 1000]);
        $person = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rina Cruz', 'kind' => 'person', 'parent_id' => $parent->id, 'is_active' => true, 'credit_limit' => 0]);

        $this->actingAs($admin)->get("/contacts/{$parent->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('contacts/Contact')
            ->where('contact.name', 'Mabini Grocers')->has('contact.people', 1)->where('contact.people.0.name', 'Rina Cruz')->where('contact.employee', null)->has('addressTypes'));

        $this->actingAs($admin)->put("/contacts/{$parent->id}", ['name' => 'Mabini Grocers Inc.', 'kind' => 'company', 'is_customer' => true, 'credit_limit' => 2500, 'tin' => '010-555-202-000',
            'addresses' => [['type' => 'main', 'line1' => 'Public market', 'city' => 'Cabanatuan']]])->assertSessionHasNoErrors();
        $parent->refresh();
        $this->assertSame('Mabini Grocers Inc.', $parent->name);
        $this->assertSame('2500.00', $parent->credit_limit);
        $this->assertSame('Public market', $parent->addresses()->firstOrFail()->line1);

        // A viewer sees the page but cannot save; another company's contact is not reachable.
        $viewer = $this->userWithPermissions($company, ['contacts.contacts.view']);
        $this->actingAs($viewer)->get("/contacts/{$person->id}")->assertOk();
        $this->actingAs($viewer)->put("/contacts/{$person->id}", ['name' => 'X', 'kind' => 'person'])->assertForbidden();
        $other = $this->makeCompany('Other');
        $this->enableModules($other, 'contacts');
        $this->actingAs($this->userWithRole($other))->get("/contacts/{$parent->id}")->assertNotFound();
    }
}
