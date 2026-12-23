<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\FiscalPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function payload(array $over = []): array
    {
        return $over + ['name' => 'Sunrise Coop', 'legal_name' => 'Sunrise Multi-Purpose Cooperative', 'tin' => '123-456-789-000',
            'tax_class' => 'vat', 'currency' => 'PHP', 'timezone' => 'Asia/Manila', 'status' => 'active',
            'costing' => 'fifo', 'invoice_prefix' => 'SI', 'coa_version' => null];
    }

    public function test_guests_cannot_reach_foundation_pages(): void
    {
        $this->get(route('foundation.companies.index'))->assertRedirect(route('login'));
    }

    public function test_super_admin_creates_a_company_with_default_roles_and_periods(): void
    {
        $root = User::factory()->create(['is_super_admin' => true]);

        $this->actingAs($root)->get('/foundation/companies/create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('foundation/Company')->where('company', null));
        $this->actingAs($root)->post(route('foundation.companies.store'), $this->payload())->assertRedirect();

        $company = Company::where('name', 'Sunrise Coop')->firstOrFail();
        $this->get("/foundation/companies/{$company->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('foundation/Company')->where('company.name', 'Sunrise Coop')->where('company.costing', 'fifo'));
        $this->assertSame('fifo', $company->setting('costing'));
        $this->assertEqualsCanonicalizing(['Admin', 'Accountant', 'Purchasing', 'Warehouse', 'Dispatcher', 'Sales', 'HR', 'External auditor'], $company->roles()->pluck('name')->all());
        $this->assertSame(12, FiscalPeriod::where('company_id', $company->id)->count());
        $this->assertTrue($root->roles()->where('name', 'Admin')->exists());
        $this->assertDatabaseHas('activity_logs', ['event' => 'company.created', 'company_id' => $company->id]);
    }

    public function test_user_without_the_create_permission_cannot_create_companies(): void
    {
        $company = $this->makeCompany();
        $user = $this->userWithPermissions($company, ['foundation.companies.view']);

        $this->actingAs($user)->post(route('foundation.companies.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->get('/foundation/companies/create')->assertForbidden();
        $this->assertSame(1, Company::count());
        $other = Company::create(['name' => 'Elsewhere', 'tax_class' => 'vat', 'currency' => 'PHP', 'timezone' => 'Asia/Manila', 'status' => 'active']);
        $this->actingAs($user)->get("/foundation/companies/{$other->id}")->assertForbidden(); // not one of theirs
    }

    public function test_validation_rejects_bad_tin_currency_and_duplicate_tin(): void
    {
        $root = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($root)->post(route('foundation.companies.store'), $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($root)->post(route('foundation.companies.store'), $this->payload(['name' => 'Other', 'tin' => '123-456-789-000']))->assertSessionHasErrors('tin');
        $this->actingAs($root)->post(route('foundation.companies.store'), $this->payload(['name' => 'X', 'tin' => 'abc', 'currency' => 'PESO']))->assertSessionHasErrors(['tin', 'currency']);
        $this->actingAs($root)->post(route('foundation.companies.store'), $this->payload(['name' => 'Y', 'tin' => null, 'costing' => 'lifo']))->assertSessionHasErrors('costing');
    }

    public function test_admin_updates_settings_but_not_another_companys(): void
    {
        $mine = $this->makeCompany('Mine');
        $theirs = $this->makeCompany('Theirs');
        $admin = $this->userWithRole($mine);

        $this->actingAs($admin)->put(route('foundation.companies.update', $mine), $this->payload(['name' => 'Mine 2']))->assertRedirect();
        $this->assertSame('Mine 2', $mine->fresh()->name);
        $this->assertSame('fifo', $mine->fresh()->setting('costing'));

        $this->actingAs($admin)->put(route('foundation.companies.update', $theirs), $this->payload(['tin' => null]))->assertForbidden();
        $this->assertSame('Theirs', $theirs->fresh()->name);
    }

    public function test_switching_company_changes_scope_and_blocks_foreign_companies(): void
    {
        $a = $this->makeCompany('Alpha');
        $b = $this->makeCompany('Beta');
        $c = $this->makeCompany('Gamma');
        $user = $this->userWithRole($a);
        $b->users()->attach($user->id);
        $user->roles()->attach($b->roles()->where('name', 'Admin')->first());

        $this->actingAs($user)->post(route('foundation.company.switch'), ['company_id' => $b->id])->assertRedirect();
        $this->actingAs($user)->get(route('foundation.roles.index'))->assertInertia(fn (Assert $p) => $p
            ->where('foundation.company.name', 'Beta')->has('foundation.companies', 2));

        $this->actingAs($user)->post(route('foundation.company.switch'), ['company_id' => $c->id])->assertForbidden();
    }

    public function test_roles_do_not_leak_between_companies(): void
    {
        $a = $this->makeCompany('Alpha');
        $b = $this->makeCompany('Beta');
        $user = $this->userWithRole($a);
        $b->users()->attach($user->id); // access to Beta but NO role there

        $this->actingAs($user)->post(route('foundation.company.switch'), ['company_id' => $b->id]);
        $this->get(route('foundation.users.index'))->assertForbidden();
    }

    public function test_first_registered_user_becomes_super_admin_only(): void
    {
        $this->post('/register', ['name' => 'First', 'email' => 'first@example.com', 'password' => 'password', 'password_confirmation' => 'password']);
        $this->post('/logout');
        $this->post('/register', ['name' => 'Second', 'email' => 'second@example.com', 'password' => 'password', 'password_confirmation' => 'password']);

        $this->assertTrue(User::where('email', 'first@example.com')->first()->is_super_admin);
        $this->assertFalse(User::where('email', 'second@example.com')->first()->is_super_admin);
    }
}
