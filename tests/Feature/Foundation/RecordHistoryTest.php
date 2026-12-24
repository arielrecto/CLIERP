<?php

namespace Tests\Feature\Foundation;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Foundation\Models\PaymentTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class RecordHistoryTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_an_edit_logs_each_changed_field_old_and_new_and_the_sheet_reads_it_back(): void
    {
        $company = $this->makeCompany('Coop');
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $term = PaymentTerm::withoutGlobalScopes()->where(['company_id' => $company->id, 'name' => 'Net 30'])->value('id');

        $this->actingAs($admin)->post('/contacts', ['name' => 'Golden Grain', 'kind' => 'company', 'is_vendor' => true])->assertSessionHasNoErrors();
        $c = Contact::where('name', 'Golden Grain')->firstOrFail();
        $this->actingAs($admin)->put("/contacts/{$c->id}", ['name' => 'Golden Grain Trading', 'kind' => 'company', 'is_vendor' => true, 'payment_term_id' => $term])->assertSessionHasNoErrors();
        // Saving with nothing changed adds nothing.
        $this->actingAs($admin)->put("/contacts/{$c->id}", ['name' => 'Golden Grain Trading', 'kind' => 'company', 'is_vendor' => true, 'payment_term_id' => $term])->assertSessionHasNoErrors();
        $this->assertSame(1, ActivityLog::where('event', 'record.changed')->count());

        $res = $this->actingAs($admin)->getJson("/foundation/activity/contact/{$c->id}")->assertOk();
        $this->assertSame(['record.changed', 'contact.created'], array_column($res->json('entries'), 'event'));
        $changes = collect($res->json('entries.0.changes'))->keyBy('label');
        $this->assertSame(['from' => 'Golden Grain', 'to' => 'Golden Grain Trading'], ['from' => $changes['name']['from'], 'to' => $changes['name']['to']]);
        // A linked record reads by its name, not its id.
        $this->assertSame([null, 'Net 30'], [$changes['payment term']['from'], $changes['payment term']['to']]);
        $this->assertSame($admin->name, $res->json('entries.0.user'));
    }

    public function test_history_follows_the_record_permission_and_stays_inside_the_company(): void
    {
        $company = $this->makeCompany('Coop');
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->post('/contacts', ['name' => 'Mine', 'kind' => 'company'])->assertSessionHasNoErrors();
        $mine = Contact::where('name', 'Mine')->firstOrFail();

        $this->actingAs($this->userWithPermissions($company, ['products.products.view']))->getJson("/foundation/activity/contact/{$mine->id}")->assertForbidden();
        $this->actingAs($admin)->getJson("/foundation/activity/nothing/{$mine->id}")->assertNotFound();

        $other = $this->makeCompany('Elsewhere');
        $this->enableModules($other, 'contacts');
        $theirs = Contact::withoutGlobalScopes()->create(['company_id' => $other->id, 'name' => 'Theirs', 'kind' => 'company']);
        $this->actingAs($admin)->getJson("/foundation/activity/contact/{$theirs->id}")->assertNotFound();
    }
}
