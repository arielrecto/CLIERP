<?php

namespace App\Modules\Accounting;

use App\Models\User;
use App\Modules\Accounting\Listeners\PostStockMovementToLedger;
use App\Modules\Accounting\Services\DashboardWidgets;
use App\Modules\Accounting\Services\LedgerGateway;
use App\Modules\Accounting\Services\StarterAssetCategories;
use App\Modules\Accounting\Services\StarterChart;
use App\Modules\Foundation\Contracts\GeneralLedger;
use App\Modules\Foundation\Events\StockMovementRecorded;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Chart of accounts and the general ledger. Statements, AP/AR and bank reconciliation join in later steps. */
class AccountingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(GeneralLedger::class, LedgerGateway::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Event::listen(StockMovementRecorded::class, PostStockMovementToLedger::class);

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'accounting',
            name: 'Accounting',
            group: 'Finance',
            icon: 'landmark',
            navigation: [
                ['title' => 'Journal entries', 'icon' => 'book-open', 'href' => '/accounting/journals', 'permission' => 'accounting.journals.view'],
                ['title' => 'Account ledger', 'icon' => 'book-text', 'href' => '/accounting/ledger', 'permission' => 'accounting.ledger.view'],
                ['title' => 'Bank reconciliation', 'icon' => 'landmark', 'href' => '/accounting/bank-reconciliation', 'permission' => 'accounting.bank.view'],
                ['title' => 'Fixed assets', 'icon' => 'building', 'href' => '/accounting/assets', 'permission' => 'accounting.assets.view'],
                ['title' => 'Year-end close', 'icon' => 'calendar-days', 'href' => '/accounting/year-end', 'permission' => 'accounting.yearend.view'],
                ['title' => 'Financial statements', 'icon' => 'file-bar-chart', 'href' => '/accounting/statements', 'permission' => 'accounting.statements.view'],
                ['title' => 'Trial balance', 'icon' => 'scale', 'href' => '/accounting/trial-balance', 'permission' => 'accounting.ledger.view'],
                ['title' => 'Chart of accounts', 'icon' => 'landmark', 'href' => '/accounting/accounts', 'permission' => 'accounting.accounts.view'],
            ],
            permissions: [
                'accounting.accounts.view', 'accounting.accounts.configure',
                'accounting.journals.view', 'accounting.journals.post', 'accounting.journals.reverse',
                'accounting.ledger.view', 'accounting.statements.view', 'accounting.yearend.view', 'accounting.yearend.close', 'accounting.assets.view', 'accounting.assets.manage', 'accounting.bank.view', 'accounting.bank.reconcile',
            ],
            onEnable: function (Company $company): void {
                $this->app->make(StarterChart::class)->seed($company);
                $this->app->make(StarterAssetCategories::class)->seed($company);
            },
            dashboard: fn (Company $company, User $user) => $this->app->make(DashboardWidgets::class)->for($company, $user),
            dashboardPermission: 'accounting.ledger.view',
        ));
    }
}
