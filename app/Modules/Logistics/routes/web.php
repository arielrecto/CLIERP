<?php

use App\Modules\Logistics\Http\Controllers\DeliveryController;
use App\Modules\Logistics\Http\Controllers\OverviewController;
use App\Modules\Logistics\Http\Controllers\ScheduleController;
use App\Modules\Logistics\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:logistics'])->prefix('logistics')->name('logistics.')->group(function () {
    Route::get('/', OverviewController::class)->middleware('can:logistics.deliveries.view')->name('overview');

    Route::get('deliveries', [DeliveryController::class, 'index'])->middleware('can:logistics.deliveries.view')->name('deliveries.index');
    Route::post('deliveries', [DeliveryController::class, 'store'])->middleware('can:logistics.deliveries.create')->name('deliveries.store');
    Route::get('deliveries/create', [DeliveryController::class, 'create'])->middleware('can:logistics.deliveries.create')->name('deliveries.create');
    Route::get('deliveries/{delivery}', [DeliveryController::class, 'show'])->whereNumber('delivery')->middleware('can:logistics.deliveries.view')->name('deliveries.show');
    Route::post('deliveries/{delivery}/ready', [DeliveryController::class, 'ready'])->middleware('can:logistics.deliveries.create')->name('deliveries.ready');
    Route::post('deliveries/{delivery}/schedule', [DeliveryController::class, 'schedule'])->middleware('can:logistics.deliveries.dispatch')->name('deliveries.schedule');
    Route::post('deliveries/{delivery}/load', [DeliveryController::class, 'load'])->middleware('can:logistics.deliveries.dispatch')->name('deliveries.load');
    Route::post('deliveries/{delivery}/dispatch', [DeliveryController::class, 'dispatch'])->middleware('can:logistics.deliveries.dispatch')->name('deliveries.dispatch');
    Route::post('deliveries/{delivery}/complete', [DeliveryController::class, 'complete'])->middleware('can:logistics.deliveries.dispatch')->name('deliveries.complete');
    Route::post('deliveries/{delivery}/fail', [DeliveryController::class, 'fail'])->middleware('can:logistics.deliveries.dispatch')->name('deliveries.fail');
    Route::post('deliveries/{delivery}/cancel', [DeliveryController::class, 'cancel'])->middleware('can:logistics.deliveries.create')->name('deliveries.cancel');

    Route::get('vehicles', [VehicleController::class, 'index'])->middleware('can:logistics.vehicles.view')->name('vehicles.index');
    Route::post('vehicles', [VehicleController::class, 'store'])->middleware('can:logistics.vehicles.manage')->name('vehicles.store');
    Route::get('vehicles/create', [VehicleController::class, 'create'])->middleware('can:logistics.vehicles.manage')->name('vehicles.create');
    Route::get('vehicles/{vehicle}', [VehicleController::class, 'show'])->middleware('can:logistics.vehicles.view')->whereNumber('vehicle')->name('vehicles.show');
    Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->middleware('can:logistics.vehicles.manage')->name('vehicles.update');

    Route::get('schedule', ScheduleController::class)->middleware('can:logistics.schedule.view')->name('schedule');
});
