<?php

namespace App\Modules\Purchasing;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Purchasing\Services\ApprovalPolicy;
use App\Modules\Purchasing\Services\DefaultApprovalRules;
use Illuminate\Support\ServiceProvider;

/**
 * Procure-to-pay: requisitions, purchase orders, goods receipts and vendor invoices with a three-way match.
 * Needs Contacts (vendors) and Products. Inventory, Accounting and Tax are optional and reached through contracts.
 */
class PurchasingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'purchasing',
            name: 'Purchasing',
            group: 'Operations',
            icon: 'shopping-cart',
            navigation: [
                ['title' => 'Requisitions', 'icon' => 'clipboard-list', 'href' => '/purchasing/requisitions', 'permission' => 'purchasing.requisitions.view'],
                ['title' => 'Purchase orders', 'icon' => 'shopping-cart', 'href' => '/purchasing/orders', 'permission' => 'purchasing.orders.view'],
                ['title' => 'Goods receipts', 'icon' => 'package-check', 'href' => '/purchasing/receipts', 'permission' => 'purchasing.receipts.view'],
                ['title' => 'Purchase invoices', 'icon' => 'receipt', 'href' => '/purchasing/invoices', 'permission' => 'purchasing.invoices.view'],
                ['title' => 'Approvals', 'icon' => 'badge-check', 'href' => '/purchasing/approvals', 'permission' => 'purchasing.approvals.view'],
            ],
            permissions: [
                'purchasing.requisitions.view', 'purchasing.requisitions.create',
                'purchasing.orders.view', 'purchasing.orders.create', 'purchasing.orders.cancel',
                'purchasing.receipts.view', 'purchasing.receipts.create',
                'purchasing.invoices.view', 'purchasing.invoices.create', 'purchasing.invoices.override',
                'purchasing.approvals.view', 'purchasing.approvals.configure',
                ...array_keys(ApprovalPolicy::TIERS),
            ],
            requires: ['contacts', 'products'],
            onEnable: fn (Company $company) => $this->app->make(DefaultApprovalRules::class)->seed($company),
        ));
    }
}
