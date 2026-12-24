<?php

namespace App\Modules\Purchasing;

use App\Models\User;
use App\Modules\Foundation\Contracts\IncomingGoods;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Services\Reopenings;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Foundation\Support\TaxableLedger;
use App\Modules\Purchasing\Models\Agreement;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use App\Modules\Purchasing\Models\VendorReturn;
use App\Modules\Purchasing\Services\ApprovalPolicy;
use App\Modules\Purchasing\Services\DashboardWidgets;
use App\Modules\Purchasing\Services\DefaultApprovalRules;
use App\Modules\Purchasing\Services\ExpectedReceipts;
use App\Modules\Purchasing\Services\OrderService;
use App\Modules\Purchasing\Services\PurchaseTaxEntries;
use App\Modules\Purchasing\Services\RequisitionService;
use App\Modules\Purchasing\Services\RfqService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * Procure-to-pay: requisitions, purchase orders, goods receipts and vendor invoices with a three-way match.
 * Needs Contacts (vendors) and Products. Inventory, Accounting and Tax are optional and reached through contracts.
 */
class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IncomingGoods::class, ExpectedReceipts::class);
        $this->app->tag([PurchaseTaxEntries::class], TaxableLedger::TAG);
    }

    public function boot(): void
    {
        $types = $this->app->make(Attachables::class);
        $types->register('requisition', Requisition::class, 'purchasing.requisitions.view', 'purchasing.requisitions.create');
        $types->register('rfq', Rfq::class, 'purchasing.rfqs.view', 'purchasing.rfqs.manage');
        $types->register('purchase_order', PurchaseOrder::class, 'purchasing.orders.view', 'purchasing.orders.create');
        $types->register('purchase_invoice', PurchaseInvoice::class, 'purchasing.invoices.view', 'purchasing.invoices.create');
        $types->register('vendor_return', VendorReturn::class, 'purchasing.returns.view', 'purchasing.returns.create');
        $types->register('purchase_agreement', Agreement::class, 'purchasing.agreements.view', 'purchasing.agreements.manage');
        $deletions = $this->app->make(Deletions::class);
        $deletions->allow('requisition', '/purchasing/requisitions', fn (Model $r) => $r instanceof Requisition && $r->status === Requisition::DRAFT ? null : 'Only a draft requisition can be deleted.');
        $deletions->allow('rfq', '/purchasing/rfqs', fn (Model $r) => $r instanceof Rfq ? $this->app->make(RfqService::class)->deleteBlocker($r) : null);
        $deletions->allow('purchase_order', '/purchasing/orders', fn (Model $o) => $o instanceof PurchaseOrder ? $this->app->make(OrderService::class)->deleteBlocker($o) : null);
        $deletions->allow('purchase_agreement', '/purchasing/agreements');
        $deletions->never('purchase_invoice', 'A bill stays on the books. Correct it while it is on hold, or settle it with a payment or vendor return.');
        $deletions->never('vendor_return', 'A vendor return stays on file. Reject it while it is pending.');
        $deletions->usedBy('warehouse', fn (int $id) => GoodsReceipt::query()->where('warehouse_id', $id)->exists() || VendorReturn::query()->where('warehouse_id', $id)->exists() ? 'Goods were received into or returned from this warehouse.' : null);

        $deletions->usedBy('department', fn (int $id) => Requisition::query()->where('department_id', $id)->exists() ? 'Purchase requisitions are filed under this department.' : null);

        $reopen = $this->app->make(Reopenings::class);
        $orders = fn () => $this->app->make(OrderService::class);
        $reopen->register('purchase_order', 'Reset to draft',
            fn (Model $o) => $o instanceof PurchaseOrder && $o->status !== PurchaseOrder::DRAFT,
            fn (Model $o) => $o instanceof PurchaseOrder ? $orders()->reopenBlocker($o) : null,
            function (Model $o) use ($orders) {
                if ($o instanceof PurchaseOrder) {
                    $orders()->reopen($o);
                }
            });
        $requisitions = fn () => $this->app->make(RequisitionService::class);
        $reopen->register('requisition', 'Reset to draft',
            fn (Model $r) => $r instanceof Requisition && $r->status !== Requisition::DRAFT,
            fn (Model $r) => $r instanceof Requisition ? $requisitions()->reopenBlocker($r) : null,
            function (Model $r) use ($requisitions) {
                if ($r instanceof Requisition) {
                    $requisitions()->reopen($r);
                }
            });
        $rfqs = fn () => $this->app->make(RfqService::class);
        $reopen->register('rfq', 'Reopen',
            fn (Model $r) => $r instanceof Rfq && $r->status !== Rfq::OPEN,
            fn (Model $r) => $r instanceof Rfq ? $rfqs()->reopenBlocker($r) : null,
            function (Model $r) use ($rfqs) {
                if ($r instanceof Rfq) {
                    $rfqs()->reopen($r);
                }
            });
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'purchasing',
            name: 'Purchasing',
            group: 'Operations',
            icon: 'shopping-cart',
            navigation: [
                ['title' => 'Overview', 'icon' => 'shopping-cart', 'href' => '/purchasing', 'permission' => 'purchasing.orders.view'],
                ['title' => 'Vendors', 'icon' => 'contact', 'href' => '/purchasing/vendors', 'permission' => 'purchasing.vendors.view'],
                ['title' => 'Agreements', 'icon' => 'scale', 'href' => '/purchasing/agreements', 'permission' => 'purchasing.agreements.view'],
                ['title' => 'Requisitions', 'icon' => 'clipboard-list', 'href' => '/purchasing/requisitions', 'permission' => 'purchasing.requisitions.view'],
                ['title' => 'RFQs and quotations', 'icon' => 'file-question', 'href' => '/purchasing/rfqs', 'permission' => 'purchasing.rfqs.view'],
                ['title' => 'Purchase orders', 'icon' => 'shopping-cart', 'href' => '/purchasing/orders', 'permission' => 'purchasing.orders.view'],
                ['title' => 'Goods receipts', 'icon' => 'package-check', 'href' => '/purchasing/receipts', 'permission' => 'purchasing.receipts.view'],
                ['title' => 'Purchase invoices', 'icon' => 'receipt', 'href' => '/purchasing/invoices', 'permission' => 'purchasing.invoices.view'],
                ['title' => 'Vendor payments', 'icon' => 'banknote', 'href' => '/purchasing/payments', 'permission' => 'purchasing.payments.view'],
                ['title' => 'Payables aging', 'icon' => 'hourglass', 'href' => '/purchasing/aging', 'permission' => 'purchasing.payments.view'],
                ['title' => 'Returns', 'icon' => 'undo', 'href' => '/purchasing/returns', 'permission' => 'purchasing.returns.view'],
                ['title' => 'Vendor performance', 'icon' => 'gauge', 'href' => '/purchasing/performance', 'permission' => 'purchasing.performance.view'],
                ['title' => 'Approvals', 'icon' => 'badge-check', 'href' => '/purchasing/approvals', 'permission' => 'purchasing.approvals.view'],
            ],
            permissions: [
                'purchasing.requisitions.view', 'purchasing.requisitions.create',
                'purchasing.orders.view', 'purchasing.orders.create', 'purchasing.orders.cancel',
                'purchasing.receipts.view', 'purchasing.receipts.create',
                'purchasing.invoices.view', 'purchasing.invoices.create', 'purchasing.invoices.override',
                'purchasing.payments.view', 'purchasing.payments.create',
                'purchasing.approvals.view', 'purchasing.approvals.configure',
                'purchasing.vendors.view', 'purchasing.agreements.view', 'purchasing.agreements.manage',
                'purchasing.rfqs.view', 'purchasing.rfqs.manage', 'purchasing.returns.view', 'purchasing.returns.create', 'purchasing.returns.approve', 'purchasing.performance.view',
                ...array_keys(ApprovalPolicy::TIERS),
            ],
            requires: ['contacts', 'products'],
            onEnable: fn (Company $company) => $this->app->make(DefaultApprovalRules::class)->seed($company),
            dashboard: fn (Company $company, User $user) => $this->app->make(DashboardWidgets::class)->for($company, $user),
            dashboardPermission: 'purchasing.orders.view',
        ));
    }
}
