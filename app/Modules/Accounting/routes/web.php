<?php

use App\Modules\Accounting\Http\Controllers\AccountController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:accounting'])->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('accounts', [AccountController::class, 'index'])->middleware('can:accounting.accounts.view')->name('accounts.index');
    Route::post('accounts', [AccountController::class, 'store'])->middleware('can:accounting.accounts.configure')->name('accounts.store');
    Route::put('accounts/{account}', [AccountController::class, 'update'])->middleware('can:accounting.accounts.configure')->name('accounts.update');
});
