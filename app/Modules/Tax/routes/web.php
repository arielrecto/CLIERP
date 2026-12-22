<?php

use App\Modules\Tax\Http\Controllers\FilingController;
use App\Modules\Tax\Http\Controllers\ReportController;
use App\Modules\Tax\Http\Controllers\TaxCodeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:tax'])->prefix('tax')->name('tax.')->group(function () {
    Route::get('codes', [TaxCodeController::class, 'index'])->middleware('can:tax.codes.view')->name('codes.index');
    Route::post('codes', [TaxCodeController::class, 'store'])->middleware('can:tax.codes.configure')->name('codes.store');
    Route::put('codes/{taxCode}', [TaxCodeController::class, 'update'])->middleware('can:tax.codes.configure')->name('codes.update');
    Route::get('calculate', [TaxCodeController::class, 'calculate'])->middleware('can:tax.codes.view')->name('calculate');

    Route::get('reports', [ReportController::class, 'index'])->middleware('can:tax.reports.view')->name('reports');
    Route::get('filings', [FilingController::class, 'index'])->middleware('can:tax.filings.view')->name('filings.index');
    Route::post('filings', [FilingController::class, 'store'])->middleware('can:tax.filings.manage')->name('filings.store');
    Route::post('filings/{filing}/move', [FilingController::class, 'move'])->middleware('can:tax.filings.manage')->name('filings.move');
});
