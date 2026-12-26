<?php

use App\Modules\Inventory\Http\Controllers\CountController;
use App\Modules\Inventory\Http\Controllers\FlowController;
use App\Modules\Inventory\Http\Controllers\LevelController;
use App\Modules\Inventory\Http\Controllers\LocationController;
use App\Modules\Inventory\Http\Controllers\LossController;
use App\Modules\Inventory\Http\Controllers\MovementController;
use App\Modules\Inventory\Http\Controllers\OverviewController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\ValuationController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:inventory'])->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('/', OverviewController::class)->middleware('can:inventory.stock.view')->name('overview');
    Route::get('incoming', [FlowController::class, 'incoming'])->middleware('can:inventory.stock.view')->name('incoming');
    Route::get('outgoing', [FlowController::class, 'outgoing'])->middleware('can:inventory.stock.view')->name('outgoing');

    Route::get('locations', [LocationController::class, 'index'])->middleware('can:inventory.locations.view')->name('locations.index');
    Route::post('warehouses/{warehouse}/zones', [LocationController::class, 'storeZone'])->middleware('can:inventory.locations.configure')->name('locations.zones');
    Route::post('warehouses/{warehouse}/bins', [LocationController::class, 'generate'])->middleware('can:inventory.locations.configure')->name('locations.generate');
    Route::post('bins/{bin}/retire', [LocationController::class, 'retire'])->middleware('can:inventory.locations.configure')->name('locations.retire');
    Route::post('locations/put-away', [LocationController::class, 'putAway'])->middleware('can:inventory.locations.putaway')->name('locations.putaway');
    Route::post('locations/move', [LocationController::class, 'move'])->middleware('can:inventory.locations.putaway')->name('locations.move');

    Route::get('replenishment', [LevelController::class, 'index'])->middleware('can:inventory.levels.view')->name('levels.index');
    Route::post('replenishment', [LevelController::class, 'store'])->middleware('can:inventory.levels.configure')->name('levels.store');
    Route::delete('replenishment/{level}', [LevelController::class, 'destroy'])->middleware('can:inventory.levels.configure')->name('levels.destroy');

    Route::get('counts', [CountController::class, 'index'])->middleware('can:inventory.counts.view')->name('counts.index');
    Route::post('counts', [CountController::class, 'store'])->middleware('can:inventory.counts.manage')->name('counts.store');
    Route::put('counts/{count}', [CountController::class, 'update'])->middleware('can:inventory.counts.manage')->name('counts.update');
    Route::post('counts/{count}/post', [CountController::class, 'post'])->middleware('can:inventory.counts.post')->name('counts.post');

    Route::get('losses', LossController::class)->middleware('can:inventory.losses.view')->name('losses');
    Route::get('valuation', ValuationController::class)->middleware('can:inventory.valuation.view')->name('valuation');

    Route::get('warehouses', [WarehouseController::class, 'index'])->middleware('can:inventory.warehouses.view')->name('warehouses.index');
    Route::post('warehouses', [WarehouseController::class, 'store'])->middleware('can:inventory.warehouses.configure')->name('warehouses.store');
    Route::get('warehouses/create', [WarehouseController::class, 'create'])->middleware('can:inventory.warehouses.configure')->name('warehouses.create');
    Route::get('warehouses/{warehouse}', [WarehouseController::class, 'show'])->middleware('can:inventory.warehouses.view')->whereNumber('warehouse')->name('warehouses.show');
    Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update'])->middleware('can:inventory.warehouses.configure')->name('warehouses.update');

    Route::get('stock', [StockController::class, 'index'])->middleware('can:inventory.stock.view')->name('stock.index');
    Route::post('stock/opening', [StockController::class, 'opening'])->middleware('can:inventory.stock.opening')->name('stock.opening');
    Route::post('stock/adjust', [StockController::class, 'adjust'])->middleware('can:inventory.stock.adjust')->name('stock.adjust');
    Route::post('stock/transfer', [StockController::class, 'transfer'])->middleware('can:inventory.stock.transfer')->name('stock.transfer');

    Route::get('movements', [MovementController::class, 'index'])->middleware('can:inventory.movements.view')->name('movements.index');
});
