<?php

use App\Http\Controllers\Admin\EmployeeImportController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('employees/import', [EmployeeImportController::class, 'index'])->name('employees.import');
    Route::post('employees/import', [EmployeeImportController::class, 'store'])->name('employees.import.store');
    Route::get('employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
});

require __DIR__.'/settings.php';
