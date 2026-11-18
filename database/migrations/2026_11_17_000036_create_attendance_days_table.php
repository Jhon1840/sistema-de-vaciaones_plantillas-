<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_days', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->date('work_date');
            $table->bigInteger('schedule_assignment_id')->nullable();
            $table->time('expected_start')->nullable();
            $table->time('expected_end')->nullable();
            $table->dateTime('actual_first_in')->nullable();
            $table->dateTime('actual_last_out')->nullable();
            $table->integer('late_minutes')->default(0);
            $table->string('status', 35);
            $table->integer('calculation_version')->default(1);
            $table->dateTime('processed_at')->nullable();
            $table->unique(['employee_id', 'work_date'], 'attendance_days_employee_id_work_date_unique');
            $table->index(['work_date', 'status'], 'attendance_days_work_date_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_days');
    }
};
