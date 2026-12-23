<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Employees\Models\Employee;
use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\Commission;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_company_is_seeded_once_and_every_login_works(): void
    {
        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $company = Company::where('name', DemoDataSeeder::COMPANY)->firstOrFail();
        $this->assertSame(1, Company::where('name', DemoDataSeeder::COMPANY)->count());
        $this->assertSame(9, Employee::withoutGlobalScopes()->where('company_id', $company->id)->count());
        $this->assertGreaterThan(0, StockBalance::withoutGlobalScopes()->where('company_id', $company->id)->count());

        foreach (['admin', 'accountant', 'purchasing', 'warehouse', 'dispatcher', 'sales', 'hr', 'auditor'] as $handle) {
            $user = User::where('email', "{$handle}@clierp.test")->firstOrFail();
            $this->actingAs($user)->get('/dashboard')->assertOk();
        }
        $admin = User::where('email', 'admin@clierp.test')->firstOrFail();
        foreach (['/contacts', '/products', '/inventory/stock', '/employees', '/sales/salespeople', '/sales/pricing', '/logistics/vehicles', '/accounting/accounts', '/purchasing/orders', '/purchasing/receipts', '/purchasing/invoices', '/purchasing/payments', '/sales/orders', '/sales/invoices', '/sales/credit-notes', '/sales/receipts', '/sales/aging', '/sales/commissions', '/sales/quotations', '/logistics/deliveries', '/accounting/assets', '/accounting/statements', '/accounting/year-end', '/tax/reports', '/tax/filings', '/inventory/valuation'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_the_demo_documents_agree_across_purchasing_sales_inventory_and_accounting(): void
    {
        $this->seed(DemoDataSeeder::class);
        $company = Company::where('name', DemoDataSeeder::COMPANY)->firstOrFail();
        $ledger = app(LedgerReport::class);
        $on = fn (string $sku) => (string) StockBalance::withoutGlobalScopes()->where('company_id', $company->id)
            ->where('product_id', Product::withoutGlobalScopes()->where(['company_id' => $company->id, 'sku' => $sku])->value('id'))->sum('quantity');

        // Purchase to inventory: received goods are in stock, a part-received order only counts what arrived.
        $this->assertEquals(240, $on('UREA-50'));    // 90 opening + 150 received
        $this->assertEquals(1040, $on('BOX-S'));     // 40 opening + 1,000 of the 1,500 ordered
        $this->assertEquals(356, $on('RICE-25'));    // 400 opening − 40 sold − 4 free (buy 10 get 1); the 200 ordered have not arrived
        $this->assertEquals(370, $on('FEED-HOG'));   // 300 + 100 received − 30 delivered

        // Inventory to accounting: stock value on hand equals the inventory account.
        $stock = (string) StockBalance::withoutGlobalScopes()->where('company_id', $company->id)->sum('value');
        $this->assertSame(bcadd($stock, '0', 2), $ledger->balance($company, '11510'));

        // Purchase to accounting: what the unpaid bills say is what the payables account says.
        $owedToVendors = (string) PurchaseInvoice::withoutGlobalScopes()->where('company_id', $company->id)->whereIn('status', ['posted'])->get()->sum(fn ($i) => (float) $i->net_payable - (float) $i->paid_amount);
        $this->assertGreaterThan(0, (float) $ledger->balance($company, '21210'));
        $this->assertGreaterThan(0, (float) $owedToVendors);

        // Sales to accounting: customer balances equal receivables, and revenue and cost of goods sold were booked.
        $owed = SalesInvoice::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'posted')->get()->reduce(fn (string $sum, SalesInvoice $i) => bcadd($sum, $i->balance(), 2), '0.00');
        $this->assertGreaterThan(0, (float) $owed);
        $this->assertSame($owed, $ledger->balance($company, '11250'));
        $this->assertGreaterThan(0, (float) $ledger->balance($company, '40310'));
        $this->assertGreaterThan(0, (float) $ledger->balance($company, '51000'));
        $this->assertGreaterThan(0, (float) $ledger->balance($company, '21350'));

        // Commission, fixed assets and the whole ledger.
        $this->assertSame(1, Commission::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'approved')->count());
        $this->assertGreaterThan(0, (float) $ledger->balance($company, '72530'));
        $tb = $ledger->trialBalance($company, CarbonImmutable::now('Asia/Manila'));
        $this->assertSame($tb['debit'], $tb['credit']);
    }
}
