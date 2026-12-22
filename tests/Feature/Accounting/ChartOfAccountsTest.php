<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Models\Account;
use App\Modules\Foundation\Services\CompanyModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class ChartOfAccountsTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'accounting');

        return [$company, $this->userWithRole($company)];
    }

    public function test_enabling_seeds_the_starter_chart_and_flags_it_unconfirmed(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'accounting');

        $accounts = Account::withoutGlobalScopes()->where('company_id', $company->id)->pluck('name', 'code');
        $this->assertSame('Accounts Receivables Trade – Current', $accounts['11250']);
        $this->assertSame('Output Tax', $accounts['21350']);
        $this->assertSame('Commission Expenses', $accounts['72260']);
        $this->assertSame('starter-unconfirmed', $company->fresh()->setting('coa_version'));
    }

    public function test_re_enabling_does_not_duplicate_or_overwrite_a_confirmed_version(): void
    {
        $company = $this->makeCompany();
        $modules = app(CompanyModules::class);
        $modules->enable($company, 'accounting');
        $company->refresh()->update(['settings' => array_merge($company->settings, ['coa_version' => 'CDA-2024'])]);
        $count = Account::withoutGlobalScopes()->where('company_id', $company->id)->count();

        $modules->disable($company, 'accounting');
        $modules->enable($company, 'accounting');

        $this->assertSame($count, Account::withoutGlobalScopes()->where('company_id', $company->id)->count());
        $this->assertSame('CDA-2024', $company->fresh()->setting('coa_version'));
    }

    public function test_the_page_warns_while_the_chart_is_unconfirmed(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->get('/accounting/accounts')->assertInertia(fn (Assert $p) => $p
            ->component('accounting/ChartOfAccounts')->where('coaVersion', 'starter-unconfirmed')->has('classes', 8)->has('accounts', 30));
    }

    public function test_class_comes_from_the_first_digit_and_balance_defaults_by_class(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/accounting/accounts', ['code' => '11200', 'name' => 'Petty Cash'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/accounting/accounts', ['code' => '40500', 'name' => 'Service Income'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/accounting/accounts', ['code' => '12900', 'name' => 'Accumulated Depreciation', 'normal_balance' => 'credit'])->assertSessionHasNoErrors();

        $petty = Account::where('code', '11200')->firstOrFail();
        $this->assertSame([1, 'debit'], [$petty->class, $petty->normal_balance]);
        $this->assertSame([4, 'credit'], [Account::where('code', '40500')->value('class'), Account::where('code', '40500')->value('normal_balance')]);
        $this->assertSame('credit', Account::where('code', '12900')->value('normal_balance'), 'a contra account can override the default');
    }

    public function test_code_rules(): void
    {
        [, $admin] = $this->setUpCompany();
        $post = fn (array $d) => $this->actingAs($admin)->post('/accounting/accounts', $d + ['name' => 'X']);

        $post(['code' => '60100'])->assertSessionHasNoErrors(); // class 6 (cost of services) exists in the CDA chart
        $post(['code' => '90100'])->assertSessionHasErrors('code');
        $post(['code' => '123'])->assertSessionHasErrors('code');
        $post(['code' => 'ABCDE'])->assertSessionHasErrors('code');
        $post(['code' => '11250'])->assertSessionHasErrors('code'); // already in the starter chart
    }

    public function test_the_code_cannot_be_changed_but_the_name_and_status_can(): void
    {
        [, $admin] = $this->setUpCompany();
        $account = Account::where('code', '11110')->firstOrFail();

        $this->actingAs($admin)->put("/accounting/accounts/{$account->id}", ['code' => '99999', 'name' => 'Cash', 'normal_balance' => 'debit', 'is_active' => false])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame(['11110', 'Cash', false], [$account->code, $account->name, $account->is_active]);
    }

    public function test_charts_are_private_per_company(): void
    {
        [, $adminA] = $this->setUpCompany('A');
        [$b] = $this->setUpCompany('B');
        $theirs = Account::withoutGlobalScopes()->where(['company_id' => $b->id, 'code' => '11110'])->firstOrFail();

        $this->actingAs($adminA)->put("/accounting/accounts/{$theirs->id}", ['name' => 'Hijacked', 'normal_balance' => 'debit'])->assertNotFound();
        $this->assertSame('Cash on Hand', $theirs->fresh()->name);
        // the same code may exist in both companies
        $this->actingAs($adminA)->post('/accounting/accounts', ['code' => '11299', 'name' => 'Own'])->assertSessionHasNoErrors();
    }

    public function test_pages_need_the_module_and_the_permission(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->get('/accounting/accounts')->assertNotFound();

        $this->enableModules($company, 'accounting');
        $sales = $this->userWithRole($company, 'Sales');
        $this->actingAs($sales)->get('/accounting/accounts')->assertForbidden();
        $this->actingAs($this->userWithRole($company, 'Accountant'))->get('/accounting/accounts')->assertOk();
    }
}
