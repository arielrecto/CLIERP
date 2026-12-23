<?php

use App\Modules\Products\Http\Controllers\ProductController;
use App\Modules\Products\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:products'])->prefix('products')->name('products.')->group(function () {
    Route::get('/', [ProductController::class, 'index'])->middleware('can:products.products.view')->name('index');
    Route::post('/', [ProductController::class, 'store'])->middleware('can:products.products.create')->name('store');
    Route::get('items/create', [ProductController::class, 'create'])->middleware('can:products.products.create')->name('create');
    Route::get('items/{product}', [ProductController::class, 'show'])->middleware('can:products.products.view')->name('show');
    Route::put('items/{product}', [ProductController::class, 'update'])->middleware('can:products.products.configure')->name('update');

    Route::get('units', [UnitController::class, 'index'])->middleware('can:products.units.view')->name('units.index');
    Route::post('units', [UnitController::class, 'store'])->middleware('can:products.units.configure')->name('units.store');
    Route::put('units/{unit}', [UnitController::class, 'update'])->middleware('can:products.units.configure')->name('units.update');
});
