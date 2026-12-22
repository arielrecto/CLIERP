<?php

namespace App\Modules\Tax;

use App\Modules\Foundation\Contracts\WithholdingRates;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Tax\Services\StarterTaxCodes;
use App\Modules\Tax\Services\WithholdingLookup;
use Illuminate\Support\ServiceProvider;

/** Tax codes and the VAT calculator. Needs Accounting because every code can post to a ledger account. */
class TaxServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WithholdingRates::class, WithholdingLookup::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'tax',
            name: 'Tax management',
            group: 'Finance',
            icon: 'percent',
            navigation: [
                ['title' => 'Tax codes', 'icon' => 'percent', 'href' => '/tax/codes', 'permission' => 'tax.codes.view'],
                ['title' => 'Tax reports', 'icon' => 'file-bar-chart', 'href' => '/tax/reports', 'permission' => 'tax.reports.view'],
                ['title' => 'BIR filings', 'icon' => 'calendar-days', 'href' => '/tax/filings', 'permission' => 'tax.filings.view'],
            ],
            permissions: ['tax.codes.view', 'tax.codes.configure', 'tax.reports.view', 'tax.filings.view', 'tax.filings.manage'],
            requires: ['accounting'],
            onEnable: fn (Company $company) => $this->app->make(StarterTaxCodes::class)->seed($company),
        ));
    }
}
