<?php

use App\Modules\Employees\Http\Controllers\DepartmentController;
use App\Modules\Employees\Http\Controllers\EmployeeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'module:employees'])->prefix('employees')->name('employees.')->group(function () {
    Route::get('/', [EmployeeController::class, 'index'])->middleware('can:employees.employees.view')->name('index');
    Route::post('/', [EmployeeController::class, 'store'])->middleware('can:employees.employees.manage')->name('store');

    Route::get('departments', [DepartmentController::class, 'index'])->middleware('can:employees.departments.view')->name('departments.index');
    Route::post('departments', [DepartmentController::class, 'store'])->middleware('can:employees.departments.manage')->name('departments.store');
    Route::get('departments/create', [DepartmentController::class, 'create'])->middleware('can:employees.departments.manage')->name('departments.create');
    Route::get('departments/{department}', [DepartmentController::class, 'show'])->middleware('can:employees.departments.view')->name('departments.show');
    Route::put('departments/{department}', [DepartmentController::class, 'update'])->middleware('can:employees.departments.manage')->name('departments.update');

    Route::get('create', [EmployeeController::class, 'create'])->middleware('can:employees.employees.manage')->name('create');
    Route::get('{employee}', [EmployeeController::class, 'show'])->middleware('can:employees.employees.view')->whereNumber('employee')->name('show');
    Route::put('{employee}', [EmployeeController::class, 'update'])->middleware('can:employees.employees.manage')->whereNumber('employee')->name('update');
    Route::post('{employee}/entries', [EmployeeController::class, 'addEntry'])->middleware('can:employees.employees.manage')->whereNumber('employee')->name('entries.store');
    Route::delete('{employee}/entries/{entry}', [EmployeeController::class, 'removeEntry'])->middleware('can:employees.employees.manage')->whereNumber('employee')->whereNumber('entry')->name('entries.destroy');
});
