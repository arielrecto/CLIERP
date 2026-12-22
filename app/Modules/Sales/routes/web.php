<?php

use App\Modules\Sales\Http\Controllers\CustomerController;
use App\Modules\Sales\Http\Controllers\InvoiceController;
use App\Modules\Sales\Http\Controllers\OrderController;
use App\Modules\Sales\Http\Controllers\OverviewController;
use App\Modules\Sales\Http\Controllers\PriceRuleController;
use App\Modules\Sales\Http\Controllers\QuotationController;
use App\Modules\Sales\Http\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:sales'])->prefix('sales')->name('sales.')->group(function () {
    Route::get('/', OverviewController::class)->middleware('can:sales.orders.view')->name('overview');

    Route::get('customers', [CustomerController::class, 'index'])->middleware('can:sales.customers.view')->name('customers.index');
    Route::put('customers/{contact}', [CustomerController::class, 'update'])->middleware('can:sales.customers.manage')->name('customers.update');

    Route::get('quotations', [QuotationController::class, 'index'])->middleware('can:sales.quotations.view')->name('quotations.index');
    Route::post('quotations', [QuotationController::class, 'store'])->middleware('can:sales.quotations.manage')->name('quotations.store');
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->middleware('can:sales.quotations.manage')->name('quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->middleware('can:sales.quotations.manage')->name('quotations.accept');
    Route::post('quotations/{quotation}/decline', [QuotationController::class, 'decline'])->middleware('can:sales.quotations.manage')->name('quotations.decline');
    Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->middleware('can:sales.orders.create')->name('quotations.convert');

    Route::get('orders', [OrderController::class, 'index'])->middleware('can:sales.orders.view')->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->middleware('can:sales.orders.create')->name('orders.store');
    Route::post('orders/{order}/approve', [OrderController::class, 'approve'])->middleware('can:sales.orders.approve')->name('orders.approve');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('can:sales.orders.create')->name('orders.cancel');
    Route::post('orders/{order}/send', [OrderController::class, 'send'])->middleware('can:sales.orders.deliver')->name('orders.send');
    Route::post('orders/{order}/deliver', [OrderController::class, 'deliver'])->middleware('can:sales.orders.deliver')->name('orders.deliver');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:sales.invoices.view')->name('invoices.index');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('can:sales.invoices.create')->name('invoices.store');
    Route::post('invoices/{invoice}/post', [InvoiceController::class, 'post'])->middleware('can:sales.invoices.post')->name('invoices.post');
    Route::delete('invoices/{invoice}', [InvoiceController::class, 'discard'])->middleware('can:sales.invoices.create')->name('invoices.discard');
    Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->middleware('can:sales.credit_notes.create')->name('invoices.credit');
    Route::get('credit-notes', [InvoiceController::class, 'creditNotes'])->middleware('can:sales.credit_notes.view')->name('credit-notes.index');

    Route::get('receipts', [ReceiptController::class, 'index'])->middleware('can:sales.receipts.view')->name('receipts.index');
    Route::post('receipts', [ReceiptController::class, 'store'])->middleware('can:sales.receipts.create')->name('receipts.store');
    Route::post('receipts/{receipt}/deposit', [ReceiptController::class, 'deposit'])->middleware('can:sales.receipts.create')->name('receipts.deposit');
    Route::get('aging', [ReceiptController::class, 'aging'])->middleware('can:sales.receipts.view')->name('aging');

    Route::get('pricing', [PriceRuleController::class, 'index'])->middleware('can:sales.pricing.view')->name('pricing.index');
    Route::get('pricing/check', [PriceRuleController::class, 'check'])->middleware('can:sales.pricing.view')->name('pricing.check');
    Route::post('pricing', [PriceRuleController::class, 'store'])->middleware('can:sales.pricing.manage')->name('pricing.store');
    Route::post('pricing/{rule}/toggle', [PriceRuleController::class, 'toggle'])->middleware('can:sales.pricing.manage')->name('pricing.toggle');
});
