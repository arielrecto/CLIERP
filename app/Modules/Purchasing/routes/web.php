<?php

use App\Modules\Purchasing\Http\Controllers\AgreementController;
use App\Modules\Purchasing\Http\Controllers\ApprovalRuleController;
use App\Modules\Purchasing\Http\Controllers\InvoiceController;
use App\Modules\Purchasing\Http\Controllers\OrderController;
use App\Modules\Purchasing\Http\Controllers\OverviewController;
use App\Modules\Purchasing\Http\Controllers\PaymentController;
use App\Modules\Purchasing\Http\Controllers\PerformanceController;
use App\Modules\Purchasing\Http\Controllers\ReceiptController;
use App\Modules\Purchasing\Http\Controllers\RequisitionController;
use App\Modules\Purchasing\Http\Controllers\ReturnController;
use App\Modules\Purchasing\Http\Controllers\RfqController;
use App\Modules\Purchasing\Http\Controllers\VendorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:purchasing'])->prefix('purchasing')->name('purchasing.')->group(function () {
    Route::get('/', OverviewController::class)->middleware('can:purchasing.orders.view')->name('overview');

    Route::get('vendors', VendorController::class)->middleware('can:purchasing.vendors.view')->name('vendors.index');
    Route::get('performance', PerformanceController::class)->middleware('can:purchasing.performance.view')->name('performance.index');

    Route::get('agreements', [AgreementController::class, 'index'])->middleware('can:purchasing.agreements.view')->name('agreements.index');
    Route::post('agreements', [AgreementController::class, 'store'])->middleware('can:purchasing.agreements.manage')->name('agreements.store');
    Route::get('agreements/create', [AgreementController::class, 'create'])->middleware('can:purchasing.agreements.manage')->name('agreements.create');
    Route::get('agreements/{agreement}', [AgreementController::class, 'show'])->whereNumber('agreement')->middleware('can:purchasing.agreements.view')->name('agreements.show');
    Route::put('agreements/{agreement}', [AgreementController::class, 'update'])->whereNumber('agreement')->middleware('can:purchasing.agreements.manage')->name('agreements.update');
    Route::post('agreements/{agreement}/toggle', [AgreementController::class, 'toggle'])->middleware('can:purchasing.agreements.manage')->name('agreements.toggle');
    Route::get('agreements/{agreement}/check', [AgreementController::class, 'check'])->middleware('can:purchasing.agreements.view')->name('agreements.check');

    Route::get('rfqs', [RfqController::class, 'index'])->middleware('can:purchasing.rfqs.view')->name('rfqs.index');
    Route::post('rfqs', [RfqController::class, 'store'])->middleware('can:purchasing.rfqs.manage')->name('rfqs.store');
    Route::get('rfqs/create', [RfqController::class, 'create'])->middleware('can:purchasing.rfqs.manage')->name('rfqs.create');
    Route::get('rfqs/{rfq}', [RfqController::class, 'show'])->whereNumber('rfq')->middleware('can:purchasing.rfqs.view')->name('rfqs.show');
    Route::put('rfqs/{rfq}', [RfqController::class, 'update'])->whereNumber('rfq')->middleware('can:purchasing.rfqs.manage')->name('rfqs.update');
    Route::get('rfqs/{rfq}/quotations/{quotation}', [RfqController::class, 'quotation'])->whereNumber(['rfq', 'quotation'])->middleware('can:purchasing.rfqs.view')->name('rfqs.quotation');
    Route::post('rfqs/{rfq}/quotations/{quotation}', [RfqController::class, 'quote'])->middleware('can:purchasing.rfqs.manage')->name('rfqs.quote');
    Route::post('rfqs/{rfq}/quotations/{quotation}/award', [RfqController::class, 'award'])->middleware(['can:purchasing.rfqs.manage', 'can:purchasing.orders.create'])->name('rfqs.award');
    Route::post('rfqs/{rfq}/close', [RfqController::class, 'close'])->middleware('can:purchasing.rfqs.manage')->name('rfqs.close');

    Route::get('requisitions', [RequisitionController::class, 'index'])->middleware('can:purchasing.requisitions.view')->name('requisitions.index');
    Route::post('requisitions', [RequisitionController::class, 'store'])->middleware('can:purchasing.requisitions.create')->name('requisitions.store');
    Route::get('requisitions/create', [RequisitionController::class, 'create'])->middleware('can:purchasing.requisitions.create')->name('requisitions.create');
    Route::get('requisitions/{requisition}', [RequisitionController::class, 'show'])->whereNumber('requisition')->middleware('can:purchasing.requisitions.view')->name('requisitions.show');
    Route::put('requisitions/{requisition}', [RequisitionController::class, 'update'])->whereNumber('requisition')->middleware('can:purchasing.requisitions.create')->name('requisitions.update');
    Route::post('requisitions/{requisition}/submit', [RequisitionController::class, 'submit'])->middleware('can:purchasing.requisitions.create')->name('requisitions.submit');
    Route::post('requisitions/{requisition}/approve', [RequisitionController::class, 'approve'])->middleware('can:purchasing.requisitions.view')->name('requisitions.approve');
    Route::post('requisitions/{requisition}/reject', [RequisitionController::class, 'reject'])->middleware('can:purchasing.requisitions.view')->name('requisitions.reject');
    Route::post('requisitions/{requisition}/convert', [RequisitionController::class, 'convert'])->middleware('can:purchasing.orders.create')->name('requisitions.convert');

    Route::get('orders', [OrderController::class, 'index'])->middleware('can:purchasing.orders.view')->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->middleware('can:purchasing.orders.create')->name('orders.store');
    Route::get('orders/create', [OrderController::class, 'create'])->middleware('can:purchasing.orders.create')->name('orders.create');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->middleware('can:purchasing.orders.view')->name('orders.show');
    Route::put('orders/{order}', [OrderController::class, 'update'])->whereNumber('order')->middleware('can:purchasing.orders.create')->name('orders.update');
    Route::post('orders/{order}/submit', [OrderController::class, 'submit'])->middleware('can:purchasing.orders.create')->name('orders.submit');
    Route::post('orders/{order}/approve', [OrderController::class, 'approve'])->middleware('can:purchasing.orders.view')->name('orders.approve');
    Route::post('orders/{order}/reject', [OrderController::class, 'reject'])->middleware('can:purchasing.orders.view')->name('orders.reject');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('can:purchasing.orders.cancel')->name('orders.cancel');

    Route::get('receipts', [ReceiptController::class, 'index'])->middleware('can:purchasing.receipts.view')->name('receipts.index');
    Route::post('orders/{order}/receipts', [ReceiptController::class, 'store'])->middleware('can:purchasing.receipts.create')->name('receipts.store');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:purchasing.invoices.view')->name('invoices.index');
    Route::get('invoices/create', [InvoiceController::class, 'create'])->middleware('can:purchasing.invoices.create')->name('invoices.create');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->middleware('can:purchasing.invoices.view')->name('invoices.show');
    Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->whereNumber('invoice')->middleware('can:purchasing.invoices.create')->name('invoices.update');
    Route::post('orders/{order}/invoices', [InvoiceController::class, 'store'])->middleware('can:purchasing.invoices.create')->name('invoices.store');
    Route::get('payments', [PaymentController::class, 'index'])->middleware('can:purchasing.payments.view')->name('payments.index');
    Route::post('payments', [PaymentController::class, 'store'])->middleware('can:purchasing.payments.create')->name('payments.store');
    Route::get('aging', [PaymentController::class, 'aging'])->middleware('can:purchasing.payments.view')->name('aging');
    Route::post('invoices/{invoice}/release', [InvoiceController::class, 'release'])->middleware('can:purchasing.invoices.override')->name('invoices.release');

    Route::get('returns', [ReturnController::class, 'index'])->middleware('can:purchasing.returns.view')->name('returns.index');
    Route::get('returns/create', [ReturnController::class, 'create'])->middleware('can:purchasing.returns.create')->name('returns.create');
    Route::get('returns/{return}', [ReturnController::class, 'show'])->whereNumber('return')->middleware('can:purchasing.returns.view')->name('returns.show');
    Route::post('orders/{order}/returns', [ReturnController::class, 'store'])->middleware('can:purchasing.returns.create')->name('returns.store');
    Route::post('returns/{return}/approve', [ReturnController::class, 'approve'])->middleware('can:purchasing.returns.approve')->name('returns.approve');
    Route::post('returns/{return}/reject', [ReturnController::class, 'reject'])->middleware('can:purchasing.returns.approve')->name('returns.reject');

    Route::get('approvals', [ApprovalRuleController::class, 'index'])->middleware('can:purchasing.approvals.view')->name('approvals.index');
    Route::put('approvals/{rule}', [ApprovalRuleController::class, 'update'])->middleware('can:purchasing.approvals.configure')->name('approvals.update');
});
