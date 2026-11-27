<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_payroll_profiles', function (Blueprint $table): void {
            $table->foreignId('employee_id')->primary()->constrained('employees');
            $table->decimal('seniority_base', 14, 2);
            $table->decimal('seniority_percent', 7, 4);
            $table->decimal('afp_percent', 7, 4);
            $table->jsonb('afp_tiers');
        });

        Schema::create('monthly_payroll_inputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods');
            $table->foreignId('employee_id')->constrained('employees');
            $table->jsonb('inputs');
            $table->unique(['period_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_payroll_inputs');
        Schema::dropIfExists('employee_payroll_profiles');
    }
};
