<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Models\ContactAddress;
use App\Modules\Employees\Models\Department;
use App\Modules\Employees\Models\Employee;
use App\Modules\Employees\Models\EmployeeEntry;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\CompanyProvisioner;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use App\Modules\Sales\Models\CommissionPlan;
use App\Modules\Sales\Models\CustomerProfile;
use App\Modules\Sales\Models\PriceRule;
use App\Modules\Sales\Models\Salesperson;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demo company for trying every business process by hand or by an automated tester.
 * Run on purpose: php artisan db:seed --class=DemoDataSeeder
 * It adds its own company and leaves any other company alone. Running it twice changes nothing.
 * Every demo login uses the password "password". See docs/demo-data.md for the scenarios.
 */
class DemoDataSeeder extends Seeder
{
    public const COMPANY = 'Bukid Multi-Purpose Cooperative (Demo)';

    private Company $company;

    public function run(): void
    {
        if (Company::where('name', self::COMPANY)->exists()) {
            $this->command?->info('Demo company already exists. Nothing changed.');

            return;
        }

        $this->company = app(CompanyProvisioner::class)->create(['name' => self::COMPANY, 'tax_class' => 'vat', 'currency' => 'PHP', 'timezone' => 'Asia/Manila', 'status' => 'active']);
        foreach (['contacts', 'employees', 'products', 'inventory', 'logistics', 'accounting', 'tax', 'purchasing', 'sales'] as $module) {
            app(CompanyModules::class)->enable($this->company, $module);
        }

        $this->contacts();
        $this->products();
        $this->employees();
        $this->users();
        $this->sales();
        $this->logistics();
        (new DemoTransactions($this->company))->run();
        $this->buyingUnits();
        $this->command?->info('Demo company ready. Sign in as admin@clierp.test / password and pick it in the company switcher.');
    }

    /** @return array<string, string> */
    private function vendors(): array
    {
        return [
            'NutriRice Mills' => '008-555-101-000', 'Luzon Feeds Inc.' => '008-555-102-000', 'Agri Supply Center' => '008-555-103-000',
            'PackRight Corp.' => '008-555-104-000', 'Golden Grain Trading' => '008-555-105-000', 'Metro Grocery Supply' => '008-555-108-000',
        ];
    }

    private function contacts(): void
    {
        $customers = [
            ['Barangay Dagat Coop', 'member', '010-555-201-000', 'Aliaga, Nueva Ecija', 500000], ['Hacienda Luntian', 'trade', '010-555-203-000', 'Talavera, Nueva Ecija', 300000],
            ['Mabini Grocers', 'trade', '010-555-202-000', 'Cabanatuan City', 150000], ['Golden Farm', 'trade', '010-555-205-000', 'Guimba, Nueva Ecija', 100000],
            ['Sta. Rosa Bakery', 'trade', '010-555-204-000', 'Sta. Rosa, Nueva Ecija', 80000], ['Lourdes Pascual', 'member', null, 'Gapan City', 20000], ['Ernesto Valdez', 'member', null, 'Gapan City', 30000],
        ];
        foreach ($customers as [$name, $type, $tin, $city, $limit]) {
            $c = $this->contact($name, ['is_customer' => true, 'is_member' => $type === 'member', 'tin' => $tin, 'credit_limit' => $limit], $city);
            CustomerProfile::withoutGlobalScopes()->firstOrCreate(['company_id' => $this->company->id, 'contact_id' => $c->id], ['customer_type' => $type]);
        }
        foreach ($this->vendors() as $name => $tin) {
            $this->contact($name, ['is_vendor' => true, 'tin' => $tin, 'withholding_atc' => 'WC158'], 'Nueva Ecija');
        }
    }

    /** @param array<string, mixed> $attributes */
    private function contact(string $name, array $attributes, string $city): Contact
    {
        $contact = Contact::withoutGlobalScopes()->create($attributes + [
            'company_id' => $this->company->id, 'name' => $name, 'kind' => 'company', 'is_active' => true, 'credit_limit' => 0,
            'email' => strtolower(trim((string) preg_replace('/[^a-z]+/i', '.', $name), '.')).'@mail.example', 'phone' => '0917 555 '.random_int(1000, 9999),
        ]);
        ContactAddress::create(['contact_id' => $contact->id, 'type' => 'main', 'line1' => 'Main office', 'city' => $city, 'province' => 'Nueva Ecija']);

        return $contact;
    }

    private function products(): void
    {
        $unit = fn (string $name) => Unit::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $name])->firstOrFail();
        $main = Warehouse::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'code' => 'MAIN'])->firstOrFail();
        $annex = Warehouse::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'code' => 'STORE', 'name' => 'Satellite store, Cabanatuan', 'address' => 'Poblacion, Cabanatuan City', 'is_active' => true, 'is_default' => false]);
        $date = CarbonImmutable::now('Asia/Manila')->startOfYear();

        // sku, name, unit, sell price, cost, opening qty at MAIN, min, max
        $items = [
            ['RICE-25', 'Rice, 25 kg sack', 'Sack', '1250', '980', '400', '100', '600'], ['RICE-50', 'Rice, 50 kg sack', 'Sack', '2400', '1900', '250', '60', '400'],
            ['FEED-HOG', 'Hog feeds, 50 kg sack', 'Sack', '1650', '1320', '300', '80', '500'], ['FEED-CHK', 'Chicken feeds, 50 kg sack', 'Sack', '1580', '1250', '180', '80', '400'],
            ['UREA-50', 'Urea fertilizer, 50 kg', 'Sack', '1980', '1600', '90', '60', '300'], ['SUGAR-1', 'Sugar, 1 kg', 'Pack', '95', '74', '1200', '300', '2000'],
            ['OIL-1L', 'Cooking oil, 1 L', 'Piece', '128', '102', '600', '200', '1200'], ['BOX-S', 'Packaging box, small', 'Box', '18', '11', '40', '200', '1500'],
        ];
        foreach ($items as [$sku, $name, $unitName, $price, $cost, $qty, $min, $max]) {
            $product = Product::withoutGlobalScopes()->create([
                'company_id' => $this->company->id, 'sku' => $sku, 'name' => $name, 'type' => $sku === 'BOX-S' ? 'packaging' : 'goods', 'can_buy' => true, 'can_sell' => $sku !== 'BOX-S',
                'is_stocked' => true, 'base_unit_id' => $unit($unitName)->id, 'list_price' => $price, 'is_active' => true,
            ]);
            app(StockLedger::class)->opening($this->company, $product, $main, $qty, $cost, $date);
            StockLevel::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'product_id' => $product->id, 'warehouse_id' => $main->id, 'min_level' => $min, 'max_level' => $max]);
            if ($sku === 'SUGAR-1') {
                app(StockLedger::class)->opening($this->company, $product, $annex, '150', $cost, $date);
            }
        }
    }

    /**
     * Some items are bought in bigger units than they are stocked and sold in: a 20-pack bale of sugar, a
     * case of 12 bottles of oil. Set after the demo documents, which are all in the base unit.
     */
    private function buyingUnits(): void
    {
        $bale = Unit::withoutGlobalScopes()->firstOrCreate(['company_id' => $this->company->id, 'name' => 'Bale'], ['abbreviation' => 'bale']);
        $case = Unit::withoutGlobalScopes()->firstOrCreate(['company_id' => $this->company->id, 'name' => 'Case'], ['abbreviation' => 'case']);
        foreach (['SUGAR-1' => [$bale, '20'], 'OIL-1L' => [$case, '12']] as $sku => [$unit, $factor]) {
            Product::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'sku' => $sku])->update(['purchase_unit_id' => $unit->id, 'purchase_factor' => $factor]);
        }
    }

    private function employees(): void
    {
        $depts = [
            ['Accounting', 'Finance', 1, 'Bookkeeping, payables, receivables and reports'], ['Purchasing', 'Operations', 0, 'Vendors, RFQs and purchase orders'],
            ['Warehouse', 'Operations', 2, 'Receiving, storage, picking and deliveries'], ['Sales', 'Commercial', 2, 'Trade accounts, members and promos'], ['Admin and HR', 'Admin', 0, 'Hiring, payroll, records and IT'],
        ];
        foreach ($depts as [$name, $division, $open, $what]) {
            Department::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => $name, 'division' => $division, 'open_positions' => $open, 'responsibilities' => $what, 'is_active' => true]);
        }

        // code number, name, department, position, type, status, manager name, hired, wage, skills
        $people = [
            ['Maria Santos', 'Accounting', 'Senior accountant', 'regular', 'active', null, '2017-06-01', '42000', [['Philippine tax (BIR)', 85], ['General ledger', 90]], [['Certified Public Accountant', 'PRC', '2013']]],
            ['Jose Reyes', 'Purchasing', 'Purchasing manager', 'regular', 'active', null, '2015-02-16', '38000', [['Negotiation', 85]], []],
            ['Ana Cruz', 'Warehouse', 'Warehouse supervisor', 'regular', 'active', null, '2018-09-03', '26000', [['Inventory control', 85]], [['Forklift operator', 'TESDA NC II', '2019']]],
            ['Ben Ramos', 'Warehouse', 'Forklift operator', 'contractual', 'on_leave', 'Ana Cruz', '2023-04-10', '16500', [['Forklift operation', 90]], []],
            ['Jenny Ocampo', 'Sales', 'Key account manager', 'regular', 'active', null, '2016-01-11', '40000', [['Key accounts', 90]], []],
            ['Grace Tan', 'Sales', 'Sales representative', 'regular', 'active', 'Jenny Ocampo', '2020-03-02', '24000', [['Member relations', 80]], []],
            ['Carlo Dizon', 'Sales', 'Sales representative', 'regular', 'active', 'Jenny Ocampo', '2019-08-19', '24000', [['Farm inputs', 85]], []],
            ['Liza Mendoza', 'Sales', 'Account officer', 'probationary', 'active', 'Jenny Ocampo', '2026-07-01', '22000', [['Account management', 65]], []],
            ['Lorna Aquino', 'Admin and HR', 'HR officer', 'regular', 'active', null, '2014-05-05', '30000', [], []],
        ];
        foreach ($people as $i => [$name, $d, $title, $type, $status, $manager, $hired, $wage, $skills, $certs]) {
            $contact = $this->contact($name, [], 'Nueva Ecija');
            $contact->update(['kind' => 'person']);
            $e = Employee::withoutGlobalScopes()->create([
                'company_id' => $this->company->id, 'code' => 'EMP-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'name' => $name, 'department_id' => $this->department($d)->id, 'job_title' => $title,
                'employment_type' => $type, 'status' => $status, 'manager_id' => $manager ? $this->employee($manager)->id : null, 'hired_on' => $hired, 'monthly_wage' => $wage, 'contact_id' => $contact->id,
                'email' => strtolower(str_replace(' ', '.', $name)).'@bukidcoop.example', 'work_location' => 'Gapan main office',
            ]);
            foreach ($skills as [$skill, $level]) {
                EmployeeEntry::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'employee_id' => $e->id, 'kind' => 'skill', 'title' => $skill, 'level' => $level]);
            }
            foreach ($certs as [$title, $issuer, $year]) {
                EmployeeEntry::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'employee_id' => $e->id, 'kind' => 'certification', 'title' => $title, 'organization' => $issuer, 'period' => $year]);
            }
        }
        foreach (['Accounting' => 'Maria Santos', 'Purchasing' => 'Jose Reyes', 'Warehouse' => 'Ana Cruz', 'Sales' => 'Jenny Ocampo', 'Admin and HR' => 'Lorna Aquino'] as $d => $m) {
            $this->department($d)->update(['manager_id' => $this->employee($m)->id]);
        }
    }

    private function department(string $name): Department
    {
        return Department::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $name])->firstOrFail();
    }

    private function employee(string $name): Employee
    {
        return Employee::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $name])->firstOrFail();
    }

    /** One login per role, linked to the matching employee where there is one. */
    private function users(): void
    {
        $logins = ['admin' => ['Admin', 'Demo Admin', null], 'accountant' => ['Accountant', 'Maria Santos', 'Maria Santos'], 'purchasing' => ['Purchasing', 'Jose Reyes', 'Jose Reyes'],
            'warehouse' => ['Warehouse', 'Ana Cruz', 'Ana Cruz'], 'dispatcher' => ['Dispatcher', 'Dispatcher Demo', null], 'sales' => ['Sales', 'Jenny Ocampo', 'Jenny Ocampo'],
            'hr' => ['HR', 'Lorna Aquino', 'Lorna Aquino'], 'auditor' => ['External auditor', 'Audit Demo', null]];
        foreach ($logins as $handle => [$role, $name, $employee]) {
            $user = User::firstOrCreate(['email' => "{$handle}@clierp.test"], ['name' => $name, 'password' => 'password', 'is_active' => true]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->company->users()->syncWithoutDetaching([$user->id]);
            $user->roles()->syncWithoutDetaching([Role::where(['company_id' => $this->company->id, 'name' => $role])->value('id')]);
            if ($employee) {
                Employee::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $employee])->update(['user_id' => $user->id]);
            }
        }
    }

    private function sales(): void
    {
        $plan = fn (string $name, string $kind, array $a) => CommissionPlan::withoutGlobalScopes()->create($a + ['company_id' => $this->company->id, 'name' => $name, 'kind' => $kind, 'rate' => 0, 'is_active' => true]);
        $flat = $plan('Flat 3%', 'flat', ['rate' => '3']);
        $tiered = $plan('Tiered 3% / 5%', 'tiered', ['rate' => '3', 'over_target_rate' => '5']);
        $bonus = $plan('2% plus bonus', 'bonus', ['rate' => '2', 'bonus' => '5000']);
        $plan('Per sack', 'per_unit', ['per_unit' => '10']);

        foreach ([['Jenny Ocampo', 'Wholesale and coop accounts', '800000', $tiered], ['Grace Tan', 'Members, Cabanatuan', '300000', $flat], ['Carlo Dizon', 'Farms and feeds, Guimba', '400000', $bonus]] as [$name, $territory, $target, $p]) {
            $employee = Employee::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'name' => $name])->firstOrFail();
            Salesperson::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => $name, 'employee_id' => $employee->id, 'territory' => $territory, 'monthly_target' => $target, 'commission_plan_id' => $p->id, 'is_active' => true]);
        }

        $rice = Product::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'sku' => 'RICE-25'])->firstOrFail();
        $feed = Product::withoutGlobalScopes()->where(['company_id' => $this->company->id, 'sku' => 'FEED-HOG'])->firstOrFail();
        $year = CarbonImmutable::now('Asia/Manila');
        $rule = fn (array $a) => PriceRule::withoutGlobalScopes()->create($a + ['company_id' => $this->company->id, 'audience' => 'all', 'is_active' => true, 'valid_from' => $year->startOfYear()->toDateString(), 'valid_to' => $year->endOfYear()->toDateString()]);
        $rule(['name' => 'Member price on rice', 'kind' => 'price_list', 'audience' => 'type', 'customer_type' => 'member', 'product_id' => $rice->id, 'rule' => 'percent', 'percent' => '4']);
        $rule(['name' => 'Feeds volume deal, 20+ sacks', 'kind' => 'deal', 'product_id' => $feed->id, 'rule' => 'volume', 'percent' => '5', 'min_quantity' => '20']);
        $rule(['name' => 'Buy 10 rice, get 1 free', 'kind' => 'promo', 'product_id' => $rice->id, 'rule' => 'free_goods', 'buy_quantity' => '10', 'get_quantity' => '1']);
    }

    private function logistics(): void
    {
        foreach ([['NEX 2468', 'Isuzu Forward, 10-wheeler', 'truck', 8000, 'Ariel Santos'], ['NDA 5678', 'Mitsubishi L300, closed van', 'van', 1000, 'Jun Tolentino'], ['NBC 1234', 'Isuzu Elf, 6-wheeler', 'truck', 4000, 'Rico Manalo']] as [$plate, $what, $type, $kg, $driver]) {
            Vehicle::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'plate' => $plate, 'description' => $what, 'vehicle_type' => $type, 'capacity_kg' => $kg, 'driver' => $driver, 'status' => Vehicle::AVAILABLE, 'is_active' => true]);
        }
    }
}
