<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('run_id');
            $table->bigInteger('employee_id');
            $table->decimal('salary_snapshot', 18, 2);
            $table->char('currency', 3)->default('BOB');
            $table->decimal('worked_days', 10, 2)->default(0);
            $table->decimal('contributed_days', 10, 2)->default(0);
            $table->decimal('unjustified_absence_days', 10, 2)->default(0);
            $table->integer('late_distinct_days')->default(0);
            $table->integer('late_discount_equivalent_days')->default(0);
            $table->decimal('total_earnings', 18, 2)->default(0);
            $table->decimal('total_deductions', 18, 2)->default(0);
            $table->decimal('employer_contributions', 18, 2)->default(0);
            $table->decimal('net_pay', 18, 2)->default(0);
            $table->jsonb('snapshot_json');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
    }
};
