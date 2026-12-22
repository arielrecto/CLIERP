<?php

namespace Tests\Feature\Products;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(string $name = 'Coop'): array
    {
        $company = $this->makeCompany($name);
        $this->enableModules($company, 'products');

        return [$company, $this->userWithRole($company)];
    }

    private function unit(string $abbr, ?int $companyId = null): int
    {
        return Unit::withoutGlobalScopes()->where(['company_id' => $companyId ?? Company::first()->id, 'abbreviation' => $abbr])->value('id');
    }

    private function payload(int $base, array $over = []): array
    {
        return $over + ['sku' => 'RICE-25', 'name' => 'Rice 25kg', 'type' => 'goods', 'can_buy' => true, 'can_sell' => true, 'is_stocked' => true, 'base_unit_id' => $base];
    }

    public function test_enabling_the_module_seeds_units_once(): void
    {
        $company = $this->makeCompany();
        $modules = app(CompanyModules::class);
        $modules->enable($company, 'products');
        $count = Unit::withoutGlobalScopes()->where('company_id', $company->id)->count();
        $this->assertGreaterThanOrEqual(8, $count);

        $modules->disable($company, 'products');
        $modules->enable($company, 'products');
        $this->assertSame($count, Unit::withoutGlobalScopes()->where('company_id', $company->id)->count());
    }

    public function test_create_a_product_with_purchase_unit_conversion(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $pc = $this->unit('pc');

        $this->actingAs($admin)->post('/products', $this->payload($pc, ['purchase_unit_id' => $this->unit('box'), 'purchase_factor' => 24]))->assertSessionHasNoErrors();

        $p = Product::where('sku', 'RICE-25')->firstOrFail();
        $this->assertSame('288', $p->purchaseToBase('12'));
        $this->assertSame('5', $p->salesToBase('5'), 'no sales unit means factor 1');
    }

    public function test_factor_resets_to_one_when_the_unit_is_the_base_unit_or_blank(): void
    {
        [, $admin] = $this->setUpCompany();
        $pc = $this->unit('pc');

        $this->actingAs($admin)->post('/products', $this->payload($pc, ['purchase_unit_id' => $pc, 'purchase_factor' => 99, 'sales_factor' => 7]));

        $p = Product::where('sku', 'RICE-25')->firstOrFail();
        $this->assertSame('1.0000', $p->purchase_factor);
        $this->assertSame('1.0000', $p->sales_factor);
    }

    public function test_a_service_cannot_be_stocked_and_a_product_needs_some_purpose(): void
    {
        [, $admin] = $this->setUpCompany();
        $pc = $this->unit('pc');

        $this->actingAs($admin)->post('/products', $this->payload($pc, ['type' => 'service', 'is_stocked' => true]))->assertSessionHasErrors('is_stocked');
        $this->actingAs($admin)->post('/products', $this->payload($pc, ['type' => 'service', 'is_stocked' => false]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/products', $this->payload($pc, ['sku' => 'X1', 'can_buy' => false, 'can_sell' => false]))->assertSessionHasErrors('can_buy');
        $this->actingAs($admin)->post('/products', $this->payload($pc, ['sku' => 'X2', 'can_buy' => false, 'can_sell' => false, 'is_consumed' => true]))->assertSessionHasNoErrors();
    }

    public function test_validation_and_sku_uniqueness_per_company(): void
    {
        [$a, $adminA] = $this->setUpCompany('A');
        [$b, $adminB] = $this->setUpCompany('B');

        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id)))->assertSessionHasNoErrors();
        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id)))->assertSessionHasErrors('sku');
        $this->actingAs($adminB)->post('/products', $this->payload($this->unit('pc', $b->id)))->assertSessionHasNoErrors(); // same SKU is fine in another company
        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id), ['sku' => 'bad sku!']))->assertSessionHasErrors('sku');
        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id), ['sku' => 'Y', 'type' => 'magic']))->assertSessionHasErrors('type');
        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id), ['sku' => 'Z', 'purchase_unit_id' => $this->unit('box', $a->id), 'purchase_factor' => 0]))->assertSessionHasErrors('purchase_factor');
    }

    public function test_units_from_another_company_are_rejected(): void
    {
        [, $adminA] = $this->setUpCompany('A');
        [$b] = $this->setUpCompany('B');

        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $b->id)))->assertSessionHasErrors('base_unit_id');
    }

    public function test_search_filter_and_company_isolation(): void
    {
        [$a, $adminA] = $this->setUpCompany('A');
        [$b, $adminB] = $this->setUpCompany('B');
        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id), ['sku' => 'A-1', 'name' => 'Sugar']));
        $this->actingAs($adminA)->post('/products', $this->payload($this->unit('pc', $a->id), ['sku' => 'A-2', 'name' => 'Consulting', 'type' => 'service', 'is_stocked' => false]));
        $this->actingAs($adminB)->post('/products', $this->payload($this->unit('pc', $b->id), ['sku' => 'B-1', 'name' => 'Sugar B']));

        $this->actingAs($adminA)->get('/products')->assertInertia(fn (Assert $p) => $p->has('products.data', 2));
        $this->actingAs($adminA)->get('/products?type=service')->assertInertia(fn (Assert $p) => $p->has('products.data', 1)->where('products.data.0.sku', 'A-2'));
        $this->actingAs($adminA)->get('/products?q=Sugar')->assertInertia(fn (Assert $p) => $p->has('products.data', 1));
        $theirs = Product::withoutGlobalScopes()->where('sku', 'B-1')->firstOrFail();
        $this->actingAs($adminA)->put("/products/items/{$theirs->id}", $this->payload($this->unit('pc', $a->id)))->assertNotFound();
    }

    public function test_units_page_create_edit_and_duplicates(): void
    {
        [, $admin] = $this->setUpCompany();

        $this->actingAs($admin)->post('/products/units', ['name' => 'Bundle', 'abbreviation' => 'bdl'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/products/units', ['name' => 'Bundle', 'abbreviation' => 'bd2'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post('/products/units', ['name' => 'Other', 'abbreviation' => 'pc'])->assertSessionHasErrors('abbreviation');

        $unit = Unit::where('abbreviation', 'bdl')->firstOrFail();
        $this->actingAs($admin)->put("/products/units/{$unit->id}", ['name' => 'Bundle', 'abbreviation' => 'bdle'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/products/units')->assertInertia(fn (Assert $p) => $p->component('products/Units'));
    }

    public function test_warehouse_role_can_look_but_not_change(): void
    {
        [$company] = $this->setUpCompany();
        $clerk = $this->userWithRole($company, 'Warehouse');

        $this->actingAs($clerk)->get('/products')->assertOk();
        $this->actingAs($clerk)->post('/products', $this->payload($this->unit('pc', $company->id)))->assertForbidden();
    }
}
