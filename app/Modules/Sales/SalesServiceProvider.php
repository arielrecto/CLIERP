<?php

namespace App\Modules\Sales;

use App\Models\User;
use App\Modules\Foundation\Events\GoodsDelivered;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Foundation\Support\ReservationBook;
use App\Modules\Foundation\Support\TaxableLedger;
use App\Modules\Sales\Listeners\RecordOrderDelivery;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\DashboardWidgets;
use App\Modules\Sales\Services\OrderReservations;
use App\Modules\Sales\Services\SalesTaxEntries;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Order-to-cash up to delivery: customers, quotations, sales orders, price rules. Needs Contacts and Products.
 * Inventory (stock reservation) and Logistics (deliveries) are optional and reached through contracts.
 */
class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([OrderReservations::class], ReservationBook::TAG);
        $this->app->tag([SalesTaxEntries::class], TaxableLedger::TAG);
    }

    public function boot(): void
    {
        $types = $this->app->make(Attachables::class);
        $types->register('quotation', Quotation::class, 'sales.quotations.view', 'sales.quotations.manage');
        $types->register('sales_order', SalesOrder::class, 'sales.orders.view', 'sales.orders.create');
        $types->register('sales_invoice', SalesInvoice::class, 'sales.invoices.view', 'sales.invoices.create');
        $types->register('salesperson', Salesperson::class, 'sales.salespeople.view', 'sales.salespeople.manage');
        Event::listen(GoodsDelivered::class, RecordOrderDelivery::class);
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'sales',
            name: 'Sales',
            group: 'Operations',
            icon: 'shopping-bag',
            navigation: [
                ['title' => 'Overview', 'icon' => 'shopping-bag', 'href' => '/sales', 'permission' => 'sales.orders.view'],
                ['title' => 'Customers', 'icon' => 'contact', 'href' => '/sales/customers', 'permission' => 'sales.customers.view'],
                ['title' => 'Quotations', 'icon' => 'file-question', 'href' => '/sales/quotations', 'permission' => 'sales.quotations.view'],
                ['title' => 'Sales orders', 'icon' => 'clipboard-list', 'href' => '/sales/orders', 'permission' => 'sales.orders.view'],
                ['title' => 'Invoices', 'icon' => 'receipt', 'href' => '/sales/invoices', 'permission' => 'sales.invoices.view'],
                ['title' => 'Credit notes', 'icon' => 'file-minus', 'href' => '/sales/credit-notes', 'permission' => 'sales.credit_notes.view'],
                ['title' => 'Payments received', 'icon' => 'banknote', 'href' => '/sales/receipts', 'permission' => 'sales.receipts.view'],
                ['title' => 'Receivables aging', 'icon' => 'hourglass', 'href' => '/sales/aging', 'permission' => 'sales.receipts.view'],
                ['title' => 'Salespeople', 'icon' => 'users', 'href' => '/sales/salespeople', 'permission' => 'sales.salespeople.view'],
                ['title' => 'Commissions', 'icon' => 'banknote', 'href' => '/sales/commissions', 'permission' => 'sales.commissions.view'],
                ['title' => 'Price lists and promos', 'icon' => 'tag', 'href' => '/sales/pricing', 'permission' => 'sales.pricing.view'],
            ],
            permissions: [
                'sales.customers.view', 'sales.customers.manage', 'sales.quotations.view', 'sales.quotations.manage',
                'sales.orders.view', 'sales.orders.create', 'sales.orders.approve', 'sales.orders.deliver',
                'sales.invoices.view', 'sales.invoices.create', 'sales.invoices.post', 'sales.credit_notes.view', 'sales.credit_notes.create',
                'sales.receipts.view', 'sales.receipts.create', 'sales.salespeople.view', 'sales.salespeople.manage', 'sales.commissions.view', 'sales.commissions.generate', 'sales.commissions.approve', 'sales.commissions.pay',
                'sales.pricing.view', 'sales.pricing.manage',
            ],
            requires: ['contacts', 'products'],
            dashboard: fn (Company $company, User $user) => $this->app->make(DashboardWidgets::class)->for($company, $user),
            dashboardPermission: 'sales.orders.view',
        ));
    }
}
