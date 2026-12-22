<?php

namespace Tests\Feature\Foundation;

use App\Modules\Foundation\Services\CompanyModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

/** The real master-data modules, each usable without the others. */
class MasterDataIndependenceTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_every_module_works_alone(): void
    {
        $routes = ['contacts' => '/contacts', 'products' => '/products', 'accounting' => '/accounting/accounts'];

        foreach ($routes as $module => $url) {
            $company = $this->makeCompany("Only {$module}");
            $this->enableModules($company, $module);
            $admin = $this->userWithRole($company);

            $this->actingAs($admin)->get($url)->assertOk();
            foreach (array_diff_key($routes, [$module => 1]) as $other) {
                $this->actingAs($admin)->get($other)->assertNotFound();
            }
            $this->actingAs($admin)->get('/tax/codes')->assertNotFound();
        }
    }

    public function test_the_menu_lists_only_what_the_company_switched_on(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'products', 'accounting', 'tax');
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->get(route('foundation.roles.index'))->assertInertia(fn (Assert $p) => $p
            ->where('foundation.navigation', fn ($nav) => collect($nav)->pluck('key')->sort()->values()->all() === ['accounting', 'foundation', 'products', 'tax']));
    }

    public function test_switching_a_module_off_keeps_its_data_for_when_it_returns(): void
    {
        $company = $this->makeCompany();
        $modules = app(CompanyModules::class);
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->post('/contacts', ['name' => 'Keeper', 'kind' => 'company']);

        $modules->disable($company, 'contacts');
        $this->actingAs($admin)->get('/contacts')->assertNotFound();
        $modules->enable($company, 'contacts');

        $this->actingAs($admin)->get('/contacts')->assertInertia(fn (Assert $p) => $p->has('contacts.data', 1)->where('contacts.data.0.name', 'Keeper'));
    }

    public function test_default_roles_cover_master_data_sensibly(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'accounting', 'tax');

        $purchasing = $this->userWithRole($company, 'Purchasing');
        $this->actingAs($purchasing)->get('/contacts')->assertOk();
        $this->actingAs($purchasing)->get('/products')->assertOk();
        $this->actingAs($purchasing)->get('/accounting/accounts')->assertForbidden();

        $accountant = $this->userWithRole($company, 'Accountant');
        $this->actingAs($accountant)->get('/tax/codes')->assertOk();
        $this->actingAs($accountant)->get('/products')->assertForbidden();

        $auditor = $this->userWithRole($company, 'External auditor');
        foreach (['/contacts', '/products', '/accounting/accounts', '/tax/codes'] as $url) {
            $this->actingAs($auditor)->get($url)->assertOk();
        }
        $this->actingAs($auditor)->post('/contacts', ['name' => 'X', 'kind' => 'company'])->assertForbidden();
    }
}
