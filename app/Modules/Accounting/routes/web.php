<?php

use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\AssetController;
use App\Modules\Accounting\Http\Controllers\BankReconciliationController;
use App\Modules\Accounting\Http\Controllers\JournalController;
use App\Modules\Accounting\Http\Controllers\LedgerController;
use App\Modules\Accounting\Http\Controllers\StatementController;
use App\Modules\Accounting\Http\Controllers\YearEndController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:accounting'])->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('accounts', [AccountController::class, 'index'])->middleware('can:accounting.accounts.view')->name('accounts.index');
    Route::post('accounts', [AccountController::class, 'store'])->middleware('can:accounting.accounts.configure')->name('accounts.store');
    Route::put('accounts/{account}', [AccountController::class, 'update'])->middleware('can:accounting.accounts.configure')->name('accounts.update');

    Route::get('journals', [JournalController::class, 'index'])->middleware('can:accounting.journals.view')->name('journals.index');
    Route::post('journals', [JournalController::class, 'store'])->middleware('can:accounting.journals.post')->name('journals.store');
    Route::post('journals/{journal}/reverse', [JournalController::class, 'reverse'])->middleware('can:accounting.journals.reverse')->name('journals.reverse');

    Route::get('bank-reconciliation', [BankReconciliationController::class, 'index'])->middleware('can:accounting.bank.view')->name('bank.index');
    Route::post('bank-reconciliation', [BankReconciliationController::class, 'store'])->middleware('can:accounting.bank.reconcile')->name('bank.store');

    Route::get('assets', [AssetController::class, 'index'])->middleware('can:accounting.assets.view')->name('assets.index');
    Route::post('assets', [AssetController::class, 'store'])->middleware('can:accounting.assets.manage')->name('assets.store');
    Route::post('assets/depreciate', [AssetController::class, 'depreciate'])->middleware('can:accounting.assets.manage')->name('assets.depreciate');
    Route::post('assets/categories', [AssetController::class, 'storeCategory'])->middleware('can:accounting.assets.manage')->name('assets.categories.store');

    Route::get('year-end', [YearEndController::class, 'index'])->middleware('can:accounting.yearend.view')->name('yearend.index');
    Route::post('year-end', [YearEndController::class, 'store'])->middleware('can:accounting.yearend.close')->name('yearend.store');

    Route::get('ledger', [LedgerController::class, 'account'])->middleware('can:accounting.ledger.view')->name('ledger.account');
    Route::get('statements', [StatementController::class, 'index'])->middleware('can:accounting.statements.view')->name('statements');
    Route::get('trial-balance', [LedgerController::class, 'trialBalance'])->middleware('can:accounting.ledger.view')->name('ledger.trial');
});
