<?php

use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeImportController;
use App\Http\Controllers\Admin\LeaveRequestController;
use App\Http\Controllers\Admin\MonthlyPayrollController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('leave', [LeaveRequestController::class, 'index'])->can('leave.view')->name('leave.index');
    Route::get('leave/create', [LeaveRequestController::class, 'create'])->can('leave.create')->name('leave.create');
    Route::get('leave/employees', [LeaveRequestController::class, 'employees'])->can('leave.create')->name('leave.employees');
    Route::get('leave/preview', [LeaveRequestController::class, 'preview'])->can('leave.create')->name('leave.preview');
    Route::post('leave', [LeaveRequestController::class, 'store'])->can('leave.create')->name('leave.store');
    Route::get('leave/{id}', [LeaveRequestController::class, 'show'])->whereNumber('id')->can('leave.view')->name('leave.show');
    Route::post('leave/{id}/decision', [LeaveRequestController::class, 'decide'])->whereNumber('id')->can('leave.decide')->name('leave.decide');
    Route::get('payroll', [MonthlyPayrollController::class, 'index'])->can('payroll.view')->name('payroll.index');
    Route::post('payroll', [MonthlyPayrollController::class, 'store'])->can('payroll.import')->name('payroll.store');
    Route::post('payroll/{period}/close', [MonthlyPayrollController::class, 'close'])->whereNumber('period')->can('payroll.close')->name('payroll.close');
    Route::get('payroll/{run}/report', [MonthlyPayrollController::class, 'report'])->whereNumber('run')->can('payroll.report')->name('payroll.report');
    Route::middleware('can:employees.import')->group(function () {
        Route::get('employees/import', [EmployeeImportController::class, 'index'])->name('employees.import');
        Route::post('employees/import', [EmployeeImportController::class, 'store'])->name('employees.import.store');
        Route::get('employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
    });
    Route::middleware('can:access.manage')->group(function () {
        Route::get('access', [AccessController::class, 'index'])->name('access.index');
        Route::post('access/roles', [AccessController::class, 'save'])->name('access.roles.store');
        Route::put('access/roles/{role}', [AccessController::class, 'save'])->whereNumber('role')->name('access.roles.update');
        Route::put('access/users/{user}/roles', [AccessController::class, 'assign'])->name('access.users.update');
    });
    Route::get('employees', [EmployeeController::class, 'index'])->can('employees.view')->name('employees.index');
    Route::get('employees/create', [EmployeeController::class, 'form'])->can('employees.create')->name('employees.create');
    Route::post('employees', [EmployeeController::class, 'save'])->can('employees.create')->name('employees.store');
    Route::get('employees/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee')->can('employees.view')->name('employees.show');
    Route::get('employees/{employee}/edit', [EmployeeController::class, 'form'])->whereNumber('employee')->can('employees.update')->name('employees.edit');
    Route::put('employees/{employee}', [EmployeeController::class, 'save'])->whereNumber('employee')->can('employees.update')->name('employees.update');
    Route::delete('employees/{employee}', [EmployeeController::class, 'archive'])->whereNumber('employee')->can('employees.archive')->name('employees.archive');
    Route::post('employees/{employee}/vacations', [EmployeeController::class, 'adjust'])->whereNumber('employee')->can('vacations.adjust')->name('employees.vacations.adjust');
});

require __DIR__.'/settings.php';
