<?php

namespace App\Modules\Inventory;

use App\Modules\Foundation\Contracts\InventoryValuation;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Events\GoodsAccepted;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Inventory\Listeners\ReceiveAcceptedGoods;
use App\Modules\Inventory\Models\Warehouse;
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
    }

    public function boot(): void
    {
        Event::listen(GoodsAccepted::class, ReceiveAcceptedGoods::class);
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'inventory',
            name: 'Inventory',
            group: 'Operations',
            icon: 'boxes',
            navigation: [
                ['title' => 'Stock', 'icon' => 'boxes', 'href' => '/inventory/stock', 'permission' => 'inventory.stock.view'],
                ['title' => 'Movements', 'icon' => 'arrow-left-right', 'href' => '/inventory/movements', 'permission' => 'inventory.movements.view'],
                ['title' => 'Warehouses', 'icon' => 'warehouse', 'href' => '/inventory/warehouses', 'permission' => 'inventory.warehouses.view'],
            ],
            permissions: [
                'inventory.warehouses.view', 'inventory.warehouses.configure',
                'inventory.stock.view', 'inventory.stock.opening', 'inventory.stock.adjust', 'inventory.stock.transfer',
                'inventory.movements.view',
            ],
            requires: ['products'],
            onEnable: function (Company $company) {
                Warehouse::withoutGlobalScopes()->firstOrCreate(
                    ['company_id' => $company->id, 'code' => 'MAIN'],
                    ['name' => 'Main warehouse', 'is_default' => true],
                );
            },
        ));
    }
}
