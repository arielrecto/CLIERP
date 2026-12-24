<?php

namespace App\Modules\Products;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Services\StarterUnits;
use Illuminate\Support\ServiceProvider;

/** Product catalogue and units. Needs only Foundation, so Inventory or Sales can be added later. */
class ProductsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->app->make(Attachables::class)->register('product', Product::class, 'products.products.view', 'products.products.configure');
        $this->app->make(Deletions::class)->allow('product', '/products');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'products',
            name: 'Products',
            group: 'Operations',
            icon: 'package',
            navigation: [
                ['title' => 'Products', 'icon' => 'package', 'href' => '/products', 'permission' => 'products.products.view'],
                ['title' => 'Units', 'icon' => 'ruler', 'href' => '/products/units', 'permission' => 'products.units.view'],
            ],
            permissions: ['products.products.view', 'products.products.create', 'products.products.configure', 'products.units.view', 'products.units.configure'],
            onEnable: fn (Company $company) => $this->app->make(StarterUnits::class)->seed($company),
        ));
    }
}
