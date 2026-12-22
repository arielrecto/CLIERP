<?php

namespace Tests\Feature\Foundation;

use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Services\PaymentDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class PaymentSetupTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_new_companies_get_the_outline_terms_and_methods(): void
    {
        $company = $this->makeCompany();

        $terms = PaymentTerm::withoutGlobalScopes()->where('company_id', $company->id)->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Immediate', 'Cash on delivery', 'Net 7', 'Net 15', 'Net 30', 'Net 45', '2/10 Net 30', '50% down payment'], $terms);
        $methods = PaymentMethod::withoutGlobalScopes()->where('company_id', $company->id)->pluck('direction', 'name');
        $this->assertCount(7, $methods);
        $this->assertSame('receive', $methods['Salary deduction']);
        $this->assertSame('both', $methods['GCash']);
    }

    public function test_seeding_twice_does_not_duplicate(): void
    {
        $company = $this->makeCompany();
        app(PaymentDefaults::class)->seed($company);

        $this->assertSame(8, PaymentTerm::withoutGlobalScopes()->where('company_id', $company->id)->count());
    }

    public function test_early_payment_term_is_stored_with_its_discount(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->post(route('foundation.payment-terms.store'), [
            'name' => '3/10 Net 60', 'type' => 'net', 'days' => 60, 'discount_percent' => 3, 'discount_days' => 10,
        ])->assertSessionHasNoErrors();

        $term = PaymentTerm::where('name', '3/10 Net 60')->firstOrFail();
        $this->assertSame(60, $term->days);
        $this->assertSame('3.00', $term->discount_percent);
        $this->assertSame(10, $term->discount_days);
    }

    public function test_term_rules_per_type(): void
    {
        $admin = $this->userWithRole($this->makeCompany());
        $post = fn (array $d) => $this->actingAs($admin)->post(route('foundation.payment-terms.store'), $d);

        $post(['name' => 'A', 'type' => 'net', 'days' => 0])->assertSessionHasErrors('days');
        $post(['name' => 'B', 'type' => 'net', 'days' => 30, 'discount_percent' => 2, 'discount_days' => 0])->assertSessionHasErrors('discount_days');
        $post(['name' => 'C', 'type' => 'net', 'days' => 10, 'discount_percent' => 2, 'discount_days' => 20])->assertSessionHasErrors('discount_days');
        $post(['name' => 'D', 'type' => 'down_payment', 'down_payment_percent' => 100])->assertSessionHasErrors('down_payment_percent');
        $post(['name' => 'E', 'type' => 'bogus'])->assertSessionHasErrors('type');
        $post(['name' => 'Net 30', 'type' => 'net', 'days' => 30])->assertSessionHasErrors('name'); // duplicate of a seeded term
    }

    public function test_fields_that_do_not_apply_to_the_type_are_cleared(): void
    {
        $admin = $this->userWithRole($this->makeCompany());
        $this->actingAs($admin)->post(route('foundation.payment-terms.store'), [
            'name' => 'Pay now', 'type' => 'immediate', 'days' => 45, 'discount_percent' => 5, 'down_payment_percent' => 30,
        ])->assertSessionHasNoErrors();

        $term = PaymentTerm::where('name', 'Pay now')->firstOrFail();
        $this->assertSame([0, '0.00', '0.00'], [$term->days, $term->discount_percent, $term->down_payment_percent]);
    }

    public function test_terms_are_private_to_each_company(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        $term = PaymentTerm::withoutGlobalScopes()->where(['company_id' => $b->id, 'name' => 'Net 30'])->firstOrFail();

        $this->actingAs($this->userWithRole($a))->put(route('foundation.payment-terms.update', $term), ['name' => 'Hacked', 'type' => 'net', 'days' => 1])->assertNotFound();
        $this->assertSame('Net 30', $term->fresh()->name);
        $this->actingAs($this->userWithRole($a))->get(route('foundation.payment-terms.index'))
            ->assertInertia(fn (Assert $p) => $p->has('terms', 8));
    }

    public function test_methods_validate_account_code_and_direction(): void
    {
        $admin = $this->userWithRole($this->makeCompany());
        $post = fn (array $d) => $this->actingAs($admin)->post(route('foundation.payment-methods.store'), $d);

        $post(['name' => 'Bank transfer', 'direction' => 'both', 'account_code' => '11120'])->assertSessionHasNoErrors();
        $post(['name' => 'X', 'direction' => 'pay_only'])->assertSessionHasErrors('direction');
        $post(['name' => 'Y', 'direction' => 'both', 'account_code' => 'cash'])->assertSessionHasErrors('account_code');
        $post(['name' => 'Cash', 'direction' => 'both'])->assertSessionHasErrors('name');
    }

    public function test_only_users_with_the_configure_permission_can_change_setup(): void
    {
        $company = $this->makeCompany();
        $viewer = $this->userWithPermissions($company, ['foundation.payments.view']);

        $this->actingAs($viewer)->get(route('foundation.payment-terms.index'))->assertOk();
        $this->actingAs($viewer)->post(route('foundation.payment-terms.store'), ['name' => 'Z', 'type' => 'immediate'])->assertForbidden();
        $this->actingAs($viewer)->post(route('foundation.payment-methods.store'), ['name' => 'Z', 'direction' => 'both'])->assertForbidden();
    }

    /** Guards route-model binding: the working company must be known BEFORE {paymentTerm} is resolved. */
    public function test_a_foreign_id_is_not_found_even_on_the_first_request_of_a_session(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        $foreign = PaymentTerm::withoutGlobalScopes()->where(['company_id' => $b->id, 'name' => 'Net 45'])->firstOrFail();
        $admin = $this->userWithRole($a);

        // Nothing has run for company A yet in this test, so no company is cached from an earlier request.
        $this->actingAs($admin)->put(route('foundation.payment-terms.update', $foreign), ['name' => 'Hijacked', 'type' => 'net', 'days' => 1])->assertNotFound();
        $this->assertSame('Net 45', $foreign->fresh()->name);
    }
}
