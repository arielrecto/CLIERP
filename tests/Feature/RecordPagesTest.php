<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Employees\Models\Department;
use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\Salesperson;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Each record opens as a page whose fields save in place, using the demo company. */
class RecordPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_records_open_as_pages_and_save_in_place(): void
    {
        $this->seed(DemoDataSeeder::class);
        $company = Company::where('name', DemoDataSeeder::COMPANY)->firstOrFail();
        $admin = User::where('email', 'admin@clierp.test')->firstOrFail();
        $this->actingAs($admin)->withSession(['company_id' => $company->id]);

        $product = Product::withoutGlobalScopes()->where(['company_id' => $company->id, 'sku' => 'RICE-25'])->firstOrFail();
        $this->get("/products/items/{$product->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('products/Product')->where('product.sku', 'RICE-25')->has('units'));
        $this->put("/products/items/{$product->id}", ['sku' => 'RICE-25', 'name' => 'Rice, 25 kg sack (premium)', 'type' => 'goods', 'can_buy' => true, 'can_sell' => true, 'is_stocked' => true, 'base_unit_id' => $product->base_unit_id, 'list_price' => 1300])->assertSessionHasNoErrors();
        $this->assertSame('1300.0000', $product->fresh()->list_price);

        $warehouse = Warehouse::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => 'STORE'])->firstOrFail();
        $this->get("/inventory/warehouses/{$warehouse->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('inventory/Warehouse')->where('warehouse.code', 'STORE')->where('warehouse.items', 1));
        $this->put("/inventory/warehouses/{$warehouse->id}", ['name' => 'Cabanatuan store', 'address' => 'Poblacion', 'is_default' => false, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('Cabanatuan store', $warehouse->fresh()->name);

        $vehicle = Vehicle::withoutGlobalScopes()->where(['company_id' => $company->id, 'plate' => 'NDA 5678'])->firstOrFail();
        $this->get("/logistics/vehicles/{$vehicle->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('logistics/Vehicle')->where('vehicle.plate', 'NDA 5678'));
        $this->put("/logistics/vehicles/{$vehicle->id}", ['plate' => 'NDA 5678', 'description' => 'Mitsubishi L300', 'status' => 'maintenance', 'odometer_km' => 54000, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('maintenance', $vehicle->fresh()->status);

        $department = Department::withoutGlobalScopes()->where(['company_id' => $company->id, 'name' => 'Sales'])->firstOrFail();
        $this->get("/employees/departments/{$department->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('employees/Department')->has('department.staff', 4));
        $this->put("/employees/departments/{$department->id}", ['name' => 'Sales', 'division' => 'Commercial', 'open_positions' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, $department->fresh()->open_positions);

        $person = Salesperson::withoutGlobalScopes()->where(['company_id' => $company->id, 'name' => 'Grace Tan'])->firstOrFail();
        $this->get("/sales/salespeople/{$person->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('sales/SalespersonRecord')->where('person.name', 'Grace Tan')->has('employees'));
        $this->put("/sales/salespeople/{$person->id}", ['name' => 'Grace Tan', 'employee_id' => $person->employee_id, 'territory' => 'Cabanatuan', 'monthly_target' => '350000', 'commission_plan_id' => $person->commission_plan_id, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('Cabanatuan', $person->fresh()->territory);
    }

    public function test_a_viewer_can_open_records_but_not_save_them(): void
    {
        $this->seed(DemoDataSeeder::class);
        $company = Company::where('name', DemoDataSeeder::COMPANY)->firstOrFail();
        $auditor = User::where('email', 'auditor@clierp.test')->firstOrFail();
        $this->actingAs($auditor)->withSession(['company_id' => $company->id]);
        $product = Product::withoutGlobalScopes()->where(['company_id' => $company->id, 'sku' => 'RICE-25'])->firstOrFail();
        $this->get("/products/items/{$product->id}")->assertOk();
        $this->put("/products/items/{$product->id}", ['sku' => 'X', 'name' => 'X', 'type' => 'goods', 'base_unit_id' => $product->base_unit_id])->assertForbidden();
    }
}
