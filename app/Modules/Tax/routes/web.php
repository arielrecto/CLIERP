<?php

use App\Modules\Tax\Http\Controllers\TaxCodeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:tax'])->prefix('tax')->name('tax.')->group(function () {
    Route::get('codes', [TaxCodeController::class, 'index'])->middleware('can:tax.codes.view')->name('codes.index');
    Route::post('codes', [TaxCodeController::class, 'store'])->middleware('can:tax.codes.configure')->name('codes.store');
    Route::put('codes/{taxCode}', [TaxCodeController::class, 'update'])->middleware('can:tax.codes.configure')->name('codes.update');
    Route::get('calculate', [TaxCodeController::class, 'calculate'])->middleware('can:tax.codes.view')->name('calculate');
});
