<?php

use App\Modules\Foundation\Http\Controllers\ActivityLogController;
use App\Modules\Foundation\Http\Controllers\CompanyController;
use App\Modules\Foundation\Http\Controllers\FileController;
use App\Modules\Foundation\Http\Controllers\FiscalPeriodController;
use App\Modules\Foundation\Http\Controllers\ModuleController;
use App\Modules\Foundation\Http\Controllers\NumberingController;
use App\Modules\Foundation\Http\Controllers\PaymentMethodController;
use App\Modules\Foundation\Http\Controllers\PaymentTermController;
use App\Modules\Foundation\Http\Controllers\RecordActionsController;
use App\Modules\Foundation\Http\Controllers\RecordActivityController;
use App\Modules\Foundation\Http\Controllers\RoleController;
use App\Modules\Foundation\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->prefix('foundation')->name('foundation.')->group(function () {
    Route::post('files', [FileController::class, 'store'])->name('files.store');
    Route::get('files/{file}', [FileController::class, 'show'])->whereNumber('file')->name('files.show');
    Route::delete('files/{file}', [FileController::class, 'destroy'])->whereNumber('file')->name('files.destroy');
    Route::get('activity/{type}/{id}', RecordActivityController::class)->where('type', '[a-z_]+')->whereNumber('id')->name('activity.record');
    Route::get('records/{type}/{id}/deletion', [RecordActionsController::class, 'deletion'])->where('type', '[a-z_]+')->whereNumber('id')->name('records.deletion');
    Route::delete('records/{type}/{id}', [RecordActionsController::class, 'destroy'])->where('type', '[a-z_]+')->whereNumber('id')->name('records.destroy');
    Route::get('records/{type}/{id}/reopening', [RecordActionsController::class, 'reopening'])->where('type', '[a-z_]+')->whereNumber('id')->name('records.reopening');
    Route::post('records/{type}/{id}/reopen', [RecordActionsController::class, 'reopen'])->where('type', '[a-z_]+')->whereNumber('id')->name('records.reopen');
    Route::get('deleted', [RecordActionsController::class, 'deleted'])->name('deleted.index');
    Route::post('deleted/{type}/{id}/restore', [RecordActionsController::class, 'restore'])->where('type', '[a-z_]+')->whereNumber('id')->name('deleted.restore');
    Route::post('company/switch', [CompanyController::class, 'switch'])->name('company.switch');

    Route::get('companies', [CompanyController::class, 'index'])->middleware('can:foundation.companies.view')->name('companies.index');
    Route::post('companies', [CompanyController::class, 'store'])->middleware('can:foundation.companies.create')->name('companies.store');
    Route::get('companies/create', [CompanyController::class, 'create'])->middleware('can:foundation.companies.create')->name('companies.create');
    Route::get('companies/{company}', [CompanyController::class, 'show'])->whereNumber('company')->middleware('can:foundation.companies.view')->name('companies.show');
    Route::put('companies/{company}', [CompanyController::class, 'update'])->middleware('can:foundation.companies.configure')->name('companies.update');

    Route::get('users', [UserController::class, 'index'])->middleware('can:foundation.users.view')->name('users.index');
    Route::post('users', [UserController::class, 'store'])->middleware('can:foundation.users.create')->name('users.store');
    Route::put('users/{user}', [UserController::class, 'update'])->middleware('can:foundation.users.configure')->name('users.update');

    Route::get('roles', [RoleController::class, 'index'])->middleware('can:foundation.roles.view')->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->middleware('can:foundation.roles.configure')->name('roles.store');
    Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('can:foundation.roles.configure')->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:foundation.roles.configure')->name('roles.destroy');

    Route::get('modules', [ModuleController::class, 'index'])->middleware('can:foundation.modules.view')->name('modules.index');
    Route::put('modules/{module}', [ModuleController::class, 'update'])->middleware('can:foundation.modules.configure')->name('modules.update');

    Route::get('periods', [FiscalPeriodController::class, 'index'])->middleware('can:foundation.periods.view')->name('periods.index');
    Route::post('periods', [FiscalPeriodController::class, 'store'])->middleware('can:foundation.periods.configure')->name('periods.store');
    Route::put('periods/{period}', [FiscalPeriodController::class, 'update'])->middleware('can:foundation.periods.configure')->name('periods.update');

    Route::get('payment-terms', [PaymentTermController::class, 'index'])->middleware('can:foundation.payments.view')->name('payment-terms.index');
    Route::post('payment-terms', [PaymentTermController::class, 'store'])->middleware('can:foundation.payments.configure')->name('payment-terms.store');
    Route::put('payment-terms/{paymentTerm}', [PaymentTermController::class, 'update'])->middleware('can:foundation.payments.configure')->name('payment-terms.update');
    Route::get('payment-methods', [PaymentMethodController::class, 'index'])->middleware('can:foundation.payments.view')->name('payment-methods.index');
    Route::post('payment-methods', [PaymentMethodController::class, 'store'])->middleware('can:foundation.payments.configure')->name('payment-methods.store');
    Route::put('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->middleware('can:foundation.payments.configure')->name('payment-methods.update');

    Route::get('numbering', [NumberingController::class, 'index'])->middleware('can:foundation.numbering.view')->name('numbering.index');
    Route::get('activity', [ActivityLogController::class, 'index'])->middleware('can:foundation.activity.view')->name('activity.index');
});
