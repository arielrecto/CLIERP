<?php

namespace App\Modules\Sales;

use App\Models\User;
use App\Modules\Foundation\Events\GoodsDelivered;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Services\Reopenings;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Foundation\Support\ReservationBook;
use App\Modules\Foundation\Support\TaxableLedger;
use App\Modules\Sales\Listeners\RecordOrderDelivery;
use App\Modules\Sales\Models\PriceRule;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\DashboardWidgets;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\OrderReservations;
use App\Modules\Sales\Services\OrderService;
use App\Modules\Sales\Services\QuotationService;
use App\Modules\Sales\Services\SalesTaxEntries;
use Illuminate\Database\Eloquent\Model;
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
        $deletions = $this->app->make(Deletions::class);
        $deletions->allow('quotation', '/sales/quotations', fn (Model $q) => $q instanceof Quotation && $q->status === Quotation::DRAFT ? null : 'Only a draft quotation can be deleted. Mark it declined instead.');
        $deletions->allow('sales_order', '/sales/orders', fn (Model $o) => $o instanceof SalesOrder ? $this->app->make(OrderService::class)->deleteBlocker($o) : null);
        $deletions->allow('sales_invoice', '/sales/invoices',
            fn (Model $i) => $i instanceof SalesInvoice && $i->status === SalesInvoice::DRAFT ? null : 'A posted invoice stays on the books. Issue a credit note instead.',
            function (Model $i) {
                if ($i instanceof SalesInvoice) {
                    $this->app->make(InvoiceService::class)->discard($i);
                }
            },
            'Its order lines were freed to be invoiced again. Invoice the order again instead.');
        $deletions->allow('salesperson', '/sales/salespeople', fn (Model $p) => SalesOrder::query()->where('salesperson_id', $p->getKey())->exists() || SalesInvoice::query()->where('salesperson_id', $p->getKey())->exists() ? 'This salesperson is on orders or invoices. Mark them inactive instead.' : null);
        $deletions->usedBy('contact', fn (int $id) => PriceRule::query()->where('contact_id', $id)->exists() ? 'A price rule is set for this customer.' : null);
        $deletions->usedBy('product', fn (int $id) => PriceRule::query()->where('product_id', $id)->exists() ? 'A price rule is set for this product.' : null);
        $deletions->usedBy('employee', fn (int $id) => Salesperson::query()->where('employee_id', $id)->exists() ? 'This employee is set up as a salesperson.' : null);
        $deletions->usedBy('warehouse', fn (int $id) => SalesOrder::query()->where('warehouse_id', $id)->exists() ? 'Sales orders ship from this warehouse.' : null);

        $reopen = $this->app->make(Reopenings::class);
        $quotes = fn () => $this->app->make(QuotationService::class);
        $reopen->register('quotation', 'Reset to draft',
            fn (Model $q) => $q instanceof Quotation && $q->status !== Quotation::DRAFT,
            fn (Model $q) => $q instanceof Quotation ? $quotes()->reopenBlocker($q) : null,
            function (Model $q) use ($quotes) {
                if ($q instanceof Quotation) {
                    $quotes()->reopen($q);
                }
            });
        $orders = fn () => $this->app->make(OrderService::class);
        $reopen->register('sales_order', 'Reset to draft',
            fn (Model $o) => $o instanceof SalesOrder && $o->status !== SalesOrder::DRAFT,
            function (Model $o) use ($orders) {
                $company = $this->app->make(CurrentCompany::class)->get();

                return $o instanceof SalesOrder && $company ? $orders()->reopenBlocker($company, $o) : null;
            },
            function (Model $o) use ($orders) {
                if ($o instanceof SalesOrder) {
                    $orders()->reopen($o);
                }
            });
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
