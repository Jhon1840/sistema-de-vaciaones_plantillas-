<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->date('hire_date')->nullable()->change();
            $table->date('seniority_date')->nullable()->change();
            $table->unique('employee_code', 'employees_employee_code_unique');
        });

        Schema::create('employee_opening_roster', function (Blueprint $table): void {
            $table->foreignId('employee_id')->primary()->constrained('employees');
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('position_id')->constrained('positions');
            $table->string('full_name', 255);
            $table->string('sex', 10);
            $table->string('phone', 80);
            $table->string('email', 255);
            $table->string('address', 255);
            $table->decimal('reported_salary', 18, 2);
            $table->char('source_fingerprint', 64);
        });
    }

    public function down(): void
    {
        if (DB::table('employees')->whereNull('hire_date')->orWhereNull('seniority_date')->exists()) {
            throw new RuntimeException('Cannot restore required employee dates while any employee dates are missing.');
        }

        Schema::dropIfExists('employee_opening_roster');

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropUnique('employees_employee_code_unique');
            $table->date('hire_date')->nullable(false)->change();
            $table->date('seniority_date')->nullable(false)->change();
        });
    }
};
