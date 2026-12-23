<?php

use App\Modules\Sales\Http\Controllers\CommissionController;
use App\Modules\Sales\Http\Controllers\CustomerController;
use App\Modules\Sales\Http\Controllers\InvoiceController;
use App\Modules\Sales\Http\Controllers\OrderController;
use App\Modules\Sales\Http\Controllers\OverviewController;
use App\Modules\Sales\Http\Controllers\PriceRuleController;
use App\Modules\Sales\Http\Controllers\QuotationController;
use App\Modules\Sales\Http\Controllers\ReceiptController;
use App\Modules\Sales\Http\Controllers\SalespersonController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:sales'])->prefix('sales')->name('sales.')->group(function () {
    Route::get('/', OverviewController::class)->middleware('can:sales.orders.view')->name('overview');

    Route::get('customers', [CustomerController::class, 'index'])->middleware('can:sales.customers.view')->name('customers.index');
    Route::put('customers/{contact}', [CustomerController::class, 'update'])->middleware('can:sales.customers.manage')->name('customers.update');

    Route::get('quotations', [QuotationController::class, 'index'])->middleware('can:sales.quotations.view')->name('quotations.index');
    Route::post('quotations', [QuotationController::class, 'store'])->middleware('can:sales.quotations.manage')->name('quotations.store');
    Route::get('quotations/create', [QuotationController::class, 'create'])->middleware('can:sales.quotations.manage')->name('quotations.create');
    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->whereNumber('quotation')->middleware('can:sales.quotations.view')->name('quotations.show');
    Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->whereNumber('quotation')->middleware('can:sales.quotations.manage')->name('quotations.update');
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->middleware('can:sales.quotations.manage')->name('quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->middleware('can:sales.quotations.manage')->name('quotations.accept');
    Route::post('quotations/{quotation}/decline', [QuotationController::class, 'decline'])->middleware('can:sales.quotations.manage')->name('quotations.decline');
    Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->middleware('can:sales.orders.create')->name('quotations.convert');

    Route::get('orders', [OrderController::class, 'index'])->middleware('can:sales.orders.view')->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->middleware('can:sales.orders.create')->name('orders.store');
    Route::get('orders/create', [OrderController::class, 'create'])->middleware('can:sales.orders.create')->name('orders.create');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->middleware('can:sales.orders.view')->name('orders.show');
    Route::put('orders/{order}', [OrderController::class, 'update'])->whereNumber('order')->middleware('can:sales.orders.create')->name('orders.update');
    Route::post('orders/{order}/approve', [OrderController::class, 'approve'])->middleware('can:sales.orders.approve')->name('orders.approve');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('can:sales.orders.create')->name('orders.cancel');
    Route::post('orders/{order}/send', [OrderController::class, 'send'])->middleware('can:sales.orders.deliver')->name('orders.send');
    Route::post('orders/{order}/deliver', [OrderController::class, 'deliver'])->middleware('can:sales.orders.deliver')->name('orders.deliver');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:sales.invoices.view')->name('invoices.index');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('can:sales.invoices.create')->name('invoices.store');
    Route::get('invoices/create', [InvoiceController::class, 'create'])->middleware('can:sales.invoices.create')->name('invoices.create');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->middleware('can:sales.invoices.view')->name('invoices.show');
    Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->whereNumber('invoice')->middleware('can:sales.invoices.create')->name('invoices.update');
    Route::post('invoices/{invoice}/post', [InvoiceController::class, 'post'])->middleware('can:sales.invoices.post')->name('invoices.post');
    Route::delete('invoices/{invoice}', [InvoiceController::class, 'discard'])->middleware('can:sales.invoices.create')->name('invoices.discard');
    Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->middleware('can:sales.credit_notes.create')->name('invoices.credit');
    Route::get('credit-notes', [InvoiceController::class, 'creditNotes'])->middleware('can:sales.credit_notes.view')->name('credit-notes.index');

    Route::get('receipts', [ReceiptController::class, 'index'])->middleware('can:sales.receipts.view')->name('receipts.index');
    Route::post('receipts', [ReceiptController::class, 'store'])->middleware('can:sales.receipts.create')->name('receipts.store');
    Route::post('receipts/{receipt}/deposit', [ReceiptController::class, 'deposit'])->middleware('can:sales.receipts.create')->name('receipts.deposit');
    Route::get('aging', [ReceiptController::class, 'aging'])->middleware('can:sales.receipts.view')->name('aging');

    Route::get('salespeople', [SalespersonController::class, 'index'])->middleware('can:sales.salespeople.view')->name('salespeople.index');
    Route::post('salespeople', [SalespersonController::class, 'store'])->middleware('can:sales.salespeople.manage')->name('salespeople.store');
    Route::get('salespeople/create', [SalespersonController::class, 'create'])->middleware('can:sales.salespeople.manage')->name('salespeople.create');
    Route::get('salespeople/{person}', [SalespersonController::class, 'show'])->middleware('can:sales.salespeople.view')->whereNumber('person')->name('salespeople.show');
    Route::put('salespeople/{person}', [SalespersonController::class, 'update'])->middleware('can:sales.salespeople.manage')->name('salespeople.update');
    Route::post('commission-plans', [SalespersonController::class, 'storePlan'])->middleware('can:sales.salespeople.manage')->name('plans.store');

    Route::get('commissions', [CommissionController::class, 'index'])->middleware('can:sales.commissions.view')->name('commissions.index');
    Route::post('commissions', [CommissionController::class, 'generate'])->middleware('can:sales.commissions.generate')->name('commissions.generate');
    Route::post('commissions/{commission}/approve', [CommissionController::class, 'approve'])->middleware('can:sales.commissions.approve')->name('commissions.approve');
    Route::post('commissions/{commission}/pay', [CommissionController::class, 'pay'])->middleware('can:sales.commissions.pay')->name('commissions.pay');

    Route::get('pricing', [PriceRuleController::class, 'index'])->middleware('can:sales.pricing.view')->name('pricing.index');
    Route::get('pricing/check', [PriceRuleController::class, 'check'])->middleware('can:sales.pricing.view')->name('pricing.check');
    Route::post('pricing', [PriceRuleController::class, 'store'])->middleware('can:sales.pricing.manage')->name('pricing.store');
    Route::post('pricing/{rule}/toggle', [PriceRuleController::class, 'toggle'])->middleware('can:sales.pricing.manage')->name('pricing.toggle');
});
