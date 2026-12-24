<?php

namespace App\Modules\Logistics;

use App\Models\User;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Foundation\Support\ReservationBook;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Logistics\Services\DashboardWidgets;
use App\Modules\Logistics\Services\DeliveryHandoff;
use App\Modules\Logistics\Services\DeliveryReservations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * Deliveries, vehicles and the dispatch schedule. Needs Products and Inventory (the stock it promises and delivers).
 * It reserves stock through a contract and raises GoodsDelivered, so Inventory and Accounting react without being imported.
 */
class LogisticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DeliveryReservations::class], ReservationBook::TAG);
        $this->app->bind(DeliveryRequests::class, DeliveryHandoff::class);
    }

    public function boot(): void
    {
        $types = $this->app->make(Attachables::class);
        $types->register('delivery', Delivery::class, 'logistics.deliveries.view', 'logistics.deliveries.create');
        $types->register('vehicle', Vehicle::class, 'logistics.vehicles.view', 'logistics.vehicles.manage');
        $deletions = $this->app->make(Deletions::class);
        $deletions->allow('delivery', '/logistics/deliveries', fn (Model $d) => match (true) {
            ! $d instanceof Delivery, $d->status !== Delivery::DRAFT => 'Only a draft delivery can be deleted. Cancel it instead.',
            $d->source_id !== null => 'This delivery was sent from another document. Cancel it instead.',
            default => null,
        });
        $deletions->allow('vehicle', '/logistics/vehicles', fn (Model $v) => Delivery::query()->where('vehicle_id', $v->getKey())->exists() ? 'This vehicle is on deliveries. Mark it inactive instead.' : null);
        $deletions->usedBy('warehouse', fn (int $id) => Delivery::query()->where('warehouse_id', $id)->exists() ? 'Deliveries leave from this warehouse.' : null);
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'logistics',
            name: 'Logistics',
            group: 'Operations',
            icon: 'truck',
            navigation: [
                ['title' => 'Overview', 'icon' => 'truck', 'href' => '/logistics', 'permission' => 'logistics.deliveries.view'],
                ['title' => 'Deliveries', 'icon' => 'package-check', 'href' => '/logistics/deliveries', 'permission' => 'logistics.deliveries.view'],
                ['title' => 'Vehicles', 'icon' => 'truck', 'href' => '/logistics/vehicles', 'permission' => 'logistics.vehicles.view'],
                ['title' => 'Schedule', 'icon' => 'calendar-days', 'href' => '/logistics/schedule', 'permission' => 'logistics.schedule.view'],
            ],
            permissions: [
                'logistics.deliveries.view', 'logistics.deliveries.create', 'logistics.deliveries.dispatch',
                'logistics.vehicles.view', 'logistics.vehicles.manage', 'logistics.schedule.view',
            ],
            requires: ['products', 'inventory'],
            dashboard: fn (Company $company, User $user) => $this->app->make(DashboardWidgets::class)->for($company, $user),
            dashboardPermission: 'logistics.deliveries.view',
        ));
    }
}
