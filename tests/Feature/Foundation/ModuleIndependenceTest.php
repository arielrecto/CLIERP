<?php

namespace Tests\Feature\Foundation;

use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

/** A client that buys only Inventory + Logistics must get a working system without any other module. */
class ModuleIndependenceTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $registry = app(ModuleRegistry::class);
        foreach (['inventory' => 'Operations', 'logistics' => 'Operations', 'sales' => 'Operations'] as $key => $group) {
            $registry->register(new ModuleDefinition($key, ucfirst($key), $group, navigation: [
                ['title' => ucfirst($key).' home', 'href' => "/{$key}-home", 'permission' => "{$key}.home.view"],
            ], permissions: ["{$key}.home.view"]));
            Route::middleware(['web', 'auth', "module:{$key}"])->get("/{$key}-home", fn () => response("{$key} ok"));
        }
        $registry->register(new ModuleDefinition('accounting', 'Accounting', 'Finance', permissions: ['accounting.home.view']));
        $registry->register(new ModuleDefinition('tax', 'Tax management', 'Finance', requires: ['accounting']));
    }

    public function test_only_enabled_modules_are_reachable_and_in_the_sidebar(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $modules = app(CompanyModules::class);
        $modules->enable($company, 'inventory');
        $modules->enable($company, 'logistics');

        $this->actingAs($admin)->get('/inventory-home')->assertOk()->assertSee('inventory ok');
        $this->actingAs($admin)->get('/logistics-home')->assertOk();
        $this->actingAs($admin)->get('/sales-home')->assertNotFound();

        $this->actingAs($admin)->get(route('foundation.users.index'))->assertInertia(fn (Assert $page) => $page
            ->where('foundation.navigation', fn ($nav) => collect($nav)->pluck('key')->sort()->values()->all() === ['foundation', 'inventory', 'logistics']));
    }

    public function test_foundation_works_with_no_other_module_enabled(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        foreach (['companies', 'users', 'roles', 'modules', 'periods', 'numbering', 'activity'] as $page) {
            $this->actingAs($admin)->get(route("foundation.{$page}.index"))->assertOk();
        }
        $this->actingAs($admin)->get('/inventory-home')->assertNotFound();
    }

    public function test_modules_are_enabled_per_company(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        app(CompanyModules::class)->enable($a, 'inventory');

        $this->assertTrue(app(CompanyModules::class)->isEnabled($a, 'inventory'));
        $this->assertFalse(app(CompanyModules::class)->isEnabled($b, 'inventory'));
    }

    public function test_hard_dependencies_are_enforced_both_ways(): void
    {
        $company = $this->makeCompany();
        $modules = app(CompanyModules::class);

        try {
            $modules->enable($company, 'tax');
            $this->fail('tax needs accounting');
        } catch (ValidationException) {
        }
        $modules->enable($company, 'accounting');
        $modules->enable($company, 'tax');

        $this->expectException(ValidationException::class);
        $modules->disable($company, 'accounting');
    }

    public function test_uninstalled_and_core_modules_cannot_be_toggled_wrongly(): void
    {
        $company = $this->makeCompany();
        $modules = app(CompanyModules::class);

        try {
            $modules->enable($company, 'purchasing'); // in the catalogue but not installed
            $this->fail('not installed');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        $modules->disable($company, 'foundation');
    }

    public function test_admin_can_toggle_modules_from_the_ui_endpoint(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->put(route('foundation.modules.update', 'inventory'), ['enabled' => true])->assertRedirect();
        $this->assertTrue(app(CompanyModules::class)->isEnabled($company, 'inventory'));
        $this->actingAs($admin)->put(route('foundation.modules.update', 'inventory'), ['enabled' => false])->assertRedirect();
        $this->assertFalse(app(CompanyModules::class)->isEnabled($company, 'inventory'));
    }

    public function test_nav_items_hidden_without_the_item_permission(): void
    {
        $company = $this->makeCompany();
        app(CompanyModules::class)->enable($company, 'inventory');
        $user = $this->userWithPermissions($company, ['foundation.users.view']);

        $this->actingAs($user)->get(route('foundation.users.index'))->assertInertia(fn (Assert $page) => $page
            ->where('foundation.navigation', fn ($nav) => collect($nav)->pluck('key')->all() === ['foundation']));
    }
}
