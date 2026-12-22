<?php

namespace App\Modules\Accounting;

use App\Modules\Accounting\Services\StarterChart;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use Illuminate\Support\ServiceProvider;

/** Chart of accounts today; ledgers, journals and statements join in the next build step. */
class AccountingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'accounting',
            name: 'Accounting',
            group: 'Finance',
            icon: 'landmark',
            navigation: [['title' => 'Chart of accounts', 'icon' => 'landmark', 'href' => '/accounting/accounts', 'permission' => 'accounting.accounts.view']],
            permissions: ['accounting.accounts.view', 'accounting.accounts.configure'],
            onEnable: fn (Company $company) => $this->app->make(StarterChart::class)->seed($company),
        ));
    }
}
