<?php

use App\Modules\Inventory\Http\Controllers\MovementController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:inventory'])->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('warehouses', [WarehouseController::class, 'index'])->middleware('can:inventory.warehouses.view')->name('warehouses.index');
    Route::post('warehouses', [WarehouseController::class, 'store'])->middleware('can:inventory.warehouses.configure')->name('warehouses.store');
    Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update'])->middleware('can:inventory.warehouses.configure')->name('warehouses.update');

    Route::get('stock', [StockController::class, 'index'])->middleware('can:inventory.stock.view')->name('stock.index');
    Route::post('stock/opening', [StockController::class, 'opening'])->middleware('can:inventory.stock.opening')->name('stock.opening');
    Route::post('stock/adjust', [StockController::class, 'adjust'])->middleware('can:inventory.stock.adjust')->name('stock.adjust');
    Route::post('stock/transfer', [StockController::class, 'transfer'])->middleware('can:inventory.stock.transfer')->name('stock.transfer');

    Route::get('movements', [MovementController::class, 'index'])->middleware('can:inventory.movements.view')->name('movements.index');
});
