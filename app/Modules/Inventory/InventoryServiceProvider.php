<?php

namespace App\Modules\Inventory;

use App\Models\User;
use App\Modules\Foundation\Contracts\InventoryValuation;
use App\Modules\Foundation\Contracts\StockAvailability;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Events\GoodsAccepted;
use App\Modules\Foundation\Events\GoodsDelivered;
use App\Modules\Foundation\Events\GoodsReturned;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Inventory\Listeners\IssueDeliveredGoods;
use App\Modules\Inventory\Listeners\IssueReturnedGoods;
use App\Modules\Inventory\Listeners\ReceiveAcceptedGoods;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\DashboardWidgets;
use App\Modules\Inventory\Services\StockFlow;
use App\Modules\Inventory\Services\StockValuation;
use App\Modules\Inventory\Services\WarehouseList;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Warehouses and the stock ledger. Works alone with Products; Accounting, if on, posts adjustments by event. */
class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(InventoryValuation::class, StockValuation::class);
        $this->app->bind(WarehouseDirectory::class, WarehouseList::class);
        $this->app->bind(StockAvailability::class, StockFlow::class);
    }

    public function boot(): void
    {
        $types = $this->app->make(Attachables::class);
        $types->register('warehouse', Warehouse::class, 'inventory.warehouses.view', 'inventory.warehouses.configure');
        $this->app->make(Deletions::class)->allow('warehouse', '/inventory/warehouses');
        Event::listen(GoodsAccepted::class, ReceiveAcceptedGoods::class);
        Event::listen(GoodsReturned::class, IssueReturnedGoods::class);
        Event::listen(GoodsDelivered::class, IssueDeliveredGoods::class);
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'inventory',
            name: 'Inventory',
            group: 'Operations',
            icon: 'boxes',
            navigation: [
                ['title' => 'Overview', 'icon' => 'boxes', 'href' => '/inventory', 'permission' => 'inventory.stock.view'],
                ['title' => 'Warehouses', 'icon' => 'warehouse', 'href' => '/inventory/warehouses', 'permission' => 'inventory.warehouses.view'],
                ['title' => 'Bin locations', 'icon' => 'map-pin', 'href' => '/inventory/locations', 'permission' => 'inventory.locations.view'],
                ['title' => 'Stock', 'icon' => 'boxes', 'href' => '/inventory/stock', 'permission' => 'inventory.stock.view'],
                ['title' => 'Replenishment', 'icon' => 'refresh-cw', 'href' => '/inventory/replenishment', 'permission' => 'inventory.levels.view'],
                ['title' => 'Movements', 'icon' => 'arrow-left-right', 'href' => '/inventory/movements', 'permission' => 'inventory.movements.view'],
                ['title' => 'Stock counts', 'icon' => 'clipboard-check', 'href' => '/inventory/counts', 'permission' => 'inventory.counts.view'],
                ['title' => 'Losses', 'icon' => 'trending-down', 'href' => '/inventory/losses', 'permission' => 'inventory.losses.view'],
                ['title' => 'Stock valuation', 'icon' => 'scale', 'href' => '/inventory/valuation', 'permission' => 'inventory.valuation.view'],
            ],
            permissions: [
                'inventory.warehouses.view', 'inventory.warehouses.configure',
                'inventory.stock.view', 'inventory.stock.opening', 'inventory.stock.adjust', 'inventory.stock.transfer',
                'inventory.movements.view',
                'inventory.locations.view', 'inventory.locations.configure', 'inventory.locations.putaway',
                'inventory.levels.view', 'inventory.levels.configure',
                'inventory.counts.view', 'inventory.counts.manage', 'inventory.counts.post',
                'inventory.losses.view', 'inventory.valuation.view',
            ],
            requires: ['products'],
            onEnable: function (Company $company) {
                Warehouse::withoutGlobalScopes()->firstOrCreate(
                    ['company_id' => $company->id, 'code' => 'MAIN'],
                    ['name' => 'Main warehouse', 'is_default' => true],
                );
            },
            dashboard: fn (Company $company, User $user) => $this->app->make(DashboardWidgets::class)->for($company, $user),
            dashboardPermission: 'inventory.stock.view',
        ));
    }
}
