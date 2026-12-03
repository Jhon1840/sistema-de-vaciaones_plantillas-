<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_employee_exclusions', function (Blueprint $table): void {
            $table->foreignId('period_id')->constrained('payroll_periods');
            $table->foreignId('employee_id')->constrained('employees');
            $table->primary(['period_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_employee_exclusions');
    }
};
