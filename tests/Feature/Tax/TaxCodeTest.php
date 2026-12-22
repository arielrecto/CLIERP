<?php

namespace Tests\Feature\Tax;

use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Tax\Models\TaxCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class TaxCodeTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'accounting', 'tax');

        return [$company, $this->userWithRole($company)];
    }

    private function payload(array $over = []): array
    {
        return $over + ['code' => 'WC158', 'name' => 'Goods 1%', 'kind' => 'ewt', 'rate' => 1, 'atc' => 'WC158', 'applies_to' => 'purchases', 'is_active' => true];
    }

    public function test_tax_cannot_be_switched_on_without_accounting_and_accounting_cannot_be_dropped_under_it(): void
    {
        $company = $this->makeCompany();
        $modules = app(CompanyModules::class);

        try {
            $modules->enable($company, 'tax');
            $this->fail('tax requires accounting');
        } catch (ValidationException) {
        }
        $this->enableModules($company, 'accounting', 'tax');
        $this->expectException(ValidationException::class);
        $modules->disable($company, 'accounting');
    }

    public function test_only_vat_zero_and_exempt_are_seeded_and_vat_points_at_the_ledger(): void
    {
        [$company] = $this->setUpCompany();

        $codes = TaxCode::withoutGlobalScopes()->where('company_id', $company->id)->get()->keyBy('code');
        $this->assertEqualsCanonicalizing(['VAT12-OUT', 'VAT12-IN', 'ZERO', 'EXEMPT'], $codes->keys()->all());
        $this->assertSame(['12.0000', '21350', 'sales'], [$codes['VAT12-OUT']->rate, $codes['VAT12-OUT']->account_code, $codes['VAT12-OUT']->applies_to]);
        $this->assertSame('12110', $codes['VAT12-IN']->account_code);
        $this->assertSame('0.0000', $codes['ZERO']->rate);
    }

    public function test_withholding_needs_an_atc_and_cannot_be_sales_only(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/tax/codes', $this->payload(['atc' => null]))->assertSessionHasErrors('atc');
        $this->actingAs($admin)->post('/tax/codes', $this->payload(['atc' => 'XYZ']))->assertSessionHasErrors('atc');
        $this->actingAs($admin)->post('/tax/codes', $this->payload(['applies_to' => 'sales']))->assertSessionHasErrors('applies_to');
        $this->actingAs($admin)->post('/tax/codes', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('WC158', TaxCode::where('code', 'WC158')->value('atc'));
    }

    public function test_zero_rated_and_exempt_are_forced_to_zero_and_other_kinds_need_a_rate(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/tax/codes', ['code' => 'Z2', 'name' => 'Zero 2', 'kind' => 'zero_rated', 'rate' => 12, 'applies_to' => 'both'])->assertSessionHasNoErrors();
        $this->assertSame('0.0000', TaxCode::where('code', 'Z2')->value('rate'));

        $this->actingAs($admin)->post('/tax/codes', ['code' => 'V0', 'name' => 'Bad VAT', 'kind' => 'vat', 'rate' => 0, 'applies_to' => 'both'])->assertSessionHasErrors('rate');
        $this->actingAs($admin)->post('/tax/codes', ['code' => 'PT', 'name' => 'Pct tax', 'kind' => 'percentage', 'rate' => 3, 'applies_to' => 'sales'])->assertSessionHasNoErrors();
    }

    public function test_the_ledger_account_must_exist_in_this_company(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/tax/codes', $this->payload(['code' => 'A1', 'account_code' => '99999']))->assertSessionHasErrors('account_code');
        $this->actingAs($admin)->post('/tax/codes', $this->payload(['code' => 'A2', 'account_code' => '21290']))->assertSessionHasNoErrors();
    }

    public function test_codes_are_unique_per_company_and_stored_uppercase(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/tax/codes', $this->payload(['code' => 'vat12-out', 'kind' => 'vat', 'atc' => null]))->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/tax/codes', $this->payload(['code' => 'wc160']))->assertSessionHasNoErrors();
        $this->assertTrue(TaxCode::where('code', 'WC160')->exists());
    }

    public function test_another_companys_code_cannot_be_edited(): void
    {
        [, $adminA] = $this->setUpCompany('A');
        [$b] = $this->setUpCompany('B');
        $theirs = TaxCode::withoutGlobalScopes()->where(['company_id' => $b->id, 'code' => 'ZERO'])->firstOrFail();

        $this->actingAs($adminA)->put("/tax/codes/{$theirs->id}", ['code' => 'ZERO', 'name' => 'Hacked', 'kind' => 'zero_rated', 'applies_to' => 'both'])->assertNotFound();
    }

    public function test_calculator_endpoint_uses_the_one_rounding_rule(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->getJson('/tax/calculate?amount=11200&rate=12&basis=inclusive&ewt_rate=2')
            ->assertOk()->assertExactJson(['exclusive' => '10000.00', 'tax' => '1200.00', 'inclusive' => '11200.00', 'withholding' => '200.00']);
        $this->actingAs($admin)->getJson('/tax/calculate?amount=1000&rate=12&basis=exclusive')
            ->assertOk()->assertExactJson(['exclusive' => '1000.00', 'tax' => '120.00', 'inclusive' => '1120.00']);
        $this->actingAs($admin)->getJson('/tax/calculate?amount=abc&rate=12&basis=inclusive')->assertStatus(422);
        $this->actingAs($admin)->getJson('/tax/calculate?amount=10&rate=120&basis=inclusive')->assertStatus(422);
    }

    public function test_tax_pages_are_hidden_when_the_module_is_off_even_for_admins(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->get('/tax/codes')->assertNotFound();
        $this->actingAs($admin)->get('/accounting/accounts')->assertOk();
    }
}
