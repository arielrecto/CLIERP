<?php

use App\Modules\Purchasing\Http\Controllers\ApprovalRuleController;
use App\Modules\Purchasing\Http\Controllers\InvoiceController;
use App\Modules\Purchasing\Http\Controllers\OrderController;
use App\Modules\Purchasing\Http\Controllers\ReceiptController;
use App\Modules\Purchasing\Http\Controllers\RequisitionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:purchasing'])->prefix('purchasing')->name('purchasing.')->group(function () {
    Route::get('requisitions', [RequisitionController::class, 'index'])->middleware('can:purchasing.requisitions.view')->name('requisitions.index');
    Route::post('requisitions', [RequisitionController::class, 'store'])->middleware('can:purchasing.requisitions.create')->name('requisitions.store');
    Route::post('requisitions/{requisition}/submit', [RequisitionController::class, 'submit'])->middleware('can:purchasing.requisitions.create')->name('requisitions.submit');
    Route::post('requisitions/{requisition}/approve', [RequisitionController::class, 'approve'])->middleware('can:purchasing.requisitions.view')->name('requisitions.approve');
    Route::post('requisitions/{requisition}/reject', [RequisitionController::class, 'reject'])->middleware('can:purchasing.requisitions.view')->name('requisitions.reject');
    Route::post('requisitions/{requisition}/convert', [RequisitionController::class, 'convert'])->middleware('can:purchasing.orders.create')->name('requisitions.convert');

    Route::get('orders', [OrderController::class, 'index'])->middleware('can:purchasing.orders.view')->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->middleware('can:purchasing.orders.create')->name('orders.store');
    Route::post('orders/{order}/submit', [OrderController::class, 'submit'])->middleware('can:purchasing.orders.create')->name('orders.submit');
    Route::post('orders/{order}/approve', [OrderController::class, 'approve'])->middleware('can:purchasing.orders.view')->name('orders.approve');
    Route::post('orders/{order}/reject', [OrderController::class, 'reject'])->middleware('can:purchasing.orders.view')->name('orders.reject');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('can:purchasing.orders.cancel')->name('orders.cancel');

    Route::get('receipts', [ReceiptController::class, 'index'])->middleware('can:purchasing.receipts.view')->name('receipts.index');
    Route::post('orders/{order}/receipts', [ReceiptController::class, 'store'])->middleware('can:purchasing.receipts.create')->name('receipts.store');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:purchasing.invoices.view')->name('invoices.index');
    Route::post('orders/{order}/invoices', [InvoiceController::class, 'store'])->middleware('can:purchasing.invoices.create')->name('invoices.store');
    Route::post('invoices/{invoice}/release', [InvoiceController::class, 'release'])->middleware('can:purchasing.invoices.override')->name('invoices.release');

    Route::get('approvals', [ApprovalRuleController::class, 'index'])->middleware('can:purchasing.approvals.view')->name('approvals.index');
    Route::put('approvals/{rule}', [ApprovalRuleController::class, 'update'])->middleware('can:purchasing.approvals.configure')->name('approvals.update');
});
