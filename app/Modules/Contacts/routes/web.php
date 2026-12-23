<?php

use App\Modules\Contacts\Http\Controllers\ContactController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:contacts'])->prefix('contacts')->name('contacts.')->group(function () {
    Route::get('/', [ContactController::class, 'index'])->middleware('can:contacts.contacts.view')->name('index');
    Route::post('/', [ContactController::class, 'store'])->middleware('can:contacts.contacts.create')->name('store');
    Route::get('create', [ContactController::class, 'create'])->middleware('can:contacts.contacts.create')->name('create');
    Route::get('{contact}', [ContactController::class, 'show'])->middleware('can:contacts.contacts.view')->whereNumber('contact')->name('show');
    Route::put('{contact}', [ContactController::class, 'update'])->middleware('can:contacts.contacts.configure')->name('update');
});
