<?php

use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeImportController;
use App\Http\Controllers\Admin\LeaveCalendarController;
use App\Http\Controllers\Admin\LeaveReportController;
use App\Http\Controllers\Admin\LeaveRequestController;
use App\Http\Controllers\Admin\MinistryPayrollReportController;
use App\Http\Controllers\Admin\MonthlyPayrollController;
use App\Http\Controllers\Admin\UserAccountController;
use App\Http\Controllers\Admin\VacationHistoryController;
use App\Http\Controllers\Admin\VacationReportController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', EnsureActiveUser::class, 'verified'])->group(function () {
    Route::redirect('dashboard', '/admin')->name('dashboard');
});

Route::middleware(['auth', EnsureActiveUser::class, 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('attendance', [AttendanceController::class, 'index'])->can('attendance.view')->name('attendance.index');
    Route::post('attendance', [AttendanceController::class, 'store'])->can('attendance.view')->can('attendance.import')->name('attendance.store');
    Route::get('attendance/days/{day}/edit', [AttendanceController::class, 'edit'])->whereNumber('day')
        ->can('attendance.view')->can('attendance.edit')->name('attendance.days.edit');
    Route::put('attendance/days/{day}', [AttendanceController::class, 'update'])->whereNumber('day')
        ->can('attendance.view')->can('attendance.edit')->name('attendance.days.update');
    Route::get('leave', [LeaveRequestController::class, 'index'])->can('leave.view')->name('leave.index');
    Route::get('leave/calendar', LeaveCalendarController::class)->can('leave.view')->name('leave.calendar');
    Route::get('leave/report', [LeaveReportController::class, 'index'])->can('leave.view')->name('leave.report');
    Route::get('leave/report.xlsx', [LeaveReportController::class, 'download'])->can('leave.view')->name('leave.report.download');
    Route::get('leave/vacation-history', VacationHistoryController::class)->can('leave.view')->name('leave.vacation-history');
    Route::get('leave/vacation-report', [VacationReportController::class, 'index'])->can('leave.view')->name('leave.vacation-report');
    Route::get('leave/vacation-report.xlsx', [VacationReportController::class, 'download'])->can('leave.view')->name('leave.vacation-report.download');
    Route::get('leave/create', [LeaveRequestController::class, 'create'])->can('leave.create')->name('leave.create');
    Route::get('leave/employees', [LeaveRequestController::class, 'employees'])->can('leave.create')->name('leave.employees');
    Route::get('leave/preview', [LeaveRequestController::class, 'preview'])->can('leave.create')->name('leave.preview');
    Route::post('leave', [LeaveRequestController::class, 'store'])->can('leave.create')->name('leave.store');
    Route::get('leave/{id}', [LeaveRequestController::class, 'show'])->whereNumber('id')->can('leave.view')->name('leave.show');
    Route::get('leave/{id}/edit', [LeaveRequestController::class, 'edit'])->whereNumber('id')->can('leave.view')->can('leave.create')->name('leave.edit');
    Route::get('leave/{id}/preview', [LeaveRequestController::class, 'previewEdit'])->whereNumber('id')->can('leave.view')->can('leave.create')->name('leave.preview-edit');
    Route::put('leave/{id}', [LeaveRequestController::class, 'update'])->whereNumber('id')->can('leave.view')->can('leave.create')->name('leave.update');
    Route::get('leave/{id}/vacation-slip', [LeaveRequestController::class, 'vacationSlip'])->whereNumber('id')->can('leave.view')->name('leave.vacation-slip');
    Route::post('leave/{id}/decision', [LeaveRequestController::class, 'decide'])->whereNumber('id')->can('leave.decide')->name('leave.decide');
    Route::post('leave/{id}/cancel', [LeaveRequestController::class, 'cancel'])->whereNumber('id')->can('leave.decide')->name('leave.cancel');
    Route::get('payroll', [MonthlyPayrollController::class, 'index'])->can('payroll.view')->name('payroll.index');
    Route::get('payroll/afp-formulas', [MonthlyPayrollController::class, 'afpFormulas'])->can('payroll.view')->name('payroll.afp-formulas');
    Route::post('payroll/afp-formulas/{employee}', [MonthlyPayrollController::class, 'savePensionRegime'])
        ->whereNumber('employee')->can('payroll.view')->can('payroll.edit')->name('payroll.afp-formulas.store');
    Route::post('payroll', [MonthlyPayrollController::class, 'store'])->can('payroll.import')->name('payroll.store');
    Route::get('payroll/month/{month}', [MonthlyPayrollController::class, 'month'])
        ->where('month', '[0-9]{4}-(0[1-9]|1[0-2])')->can('payroll.view')->name('payroll.month.show');
    Route::get('payroll/month/{month}/report', [MonthlyPayrollController::class, 'monthReport'])
        ->where('month', '[0-9]{4}-(0[1-9]|1[0-2])')->can('payroll.view')->can('payroll.report')->name('payroll.month.report');
    Route::prefix('payroll/month/{month}/ministry')->where(['month' => '[0-9]{4}-(0[1-9]|1[0-2])'])
        ->can('payroll.view')->can('payroll.report')->name('payroll.ministry.')->group(function () {
            Route::get('/', [MinistryPayrollReportController::class, 'show'])->name('show');
            Route::get('{format}', [MinistryPayrollReportController::class, 'download'])
                ->whereIn('format', ['xlsx'])->name('download');
        });
    Route::get('payroll/month/{month}/history', [MonthlyPayrollController::class, 'monthHistory'])
        ->where('month', '[0-9]{4}-(0[1-9]|1[0-2])')->can('payroll.view')->name('payroll.month.history');
    Route::get('payroll/{run}', [MonthlyPayrollController::class, 'show'])->whereNumber('run')->can('payroll.view')->can('payroll.report')->name('payroll.show');
    Route::post('payroll/{run}/slips', [MonthlyPayrollController::class, 'slips'])->whereNumber('run')->can('payroll.view')->can('payroll.report')->name('payroll.slips');
    Route::get('payroll/{run}/report', [MonthlyPayrollController::class, 'report'])->whereNumber('run')->can('payroll.report')->name('payroll.report');
    Route::middleware('can:employees.import')->group(function () {
        Route::get('employees/import', [EmployeeImportController::class, 'index'])->name('employees.import');
        Route::post('employees/import', [EmployeeImportController::class, 'store'])->name('employees.import.store');
        Route::get('employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
    });
    Route::middleware('can:access.manage')->group(function () {
        Route::get('accounts', [UserAccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/create', [UserAccountController::class, 'form'])->name('accounts.create');
        Route::post('accounts', [UserAccountController::class, 'save'])->name('accounts.store');
        Route::get('accounts/{account}/edit', [UserAccountController::class, 'form'])->whereNumber('account')->name('accounts.edit');
        Route::put('accounts/{account}', [UserAccountController::class, 'save'])->whereNumber('account')->name('accounts.update');
        Route::delete('accounts/{account}', [UserAccountController::class, 'destroy'])->whereNumber('account')->name('accounts.destroy');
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
    Route::patch('employees/{employee}/status', [EmployeeController::class, 'updateStatus'])->whereNumber('employee')->can('employees.update')->name('employees.status');
    Route::post('employees/{employee}/vacations', [EmployeeController::class, 'adjust'])->whereNumber('employee')->can('vacations.adjust')->name('employees.vacations.adjust');
});

require __DIR__.'/settings.php';
