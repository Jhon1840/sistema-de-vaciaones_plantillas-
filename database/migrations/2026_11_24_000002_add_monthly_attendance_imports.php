<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_schedule_days', function (Blueprint $table): void {
            $table->unsignedSmallInteger('morning_tolerance_minutes')->nullable();
            $table->unsignedSmallInteger('afternoon_tolerance_minutes')->nullable();
        });

        Schema::create('attendance_months', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->date('month_start');
            $table->date('through_date');
            $table->foreignId('imported_by')->constrained('users');
            $table->dateTime('imported_at');
            $table->unsignedInteger('source_rows');
            $table->unsignedInteger('stored_events');
            $table->unsignedInteger('identity_warnings');
            $table->unique(['company_id', 'month_start']);
        });

        foreach (['attendance_events', 'attendance_days'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('attendance_month_id')->nullable()->constrained();
                $table->foreignId('branch_id')->nullable()->constrained();
                $table->index(['attendance_month_id', 'employee_id']);
            });
        }
        Schema::table('attendance_days', function (Blueprint $table): void {
            $table->unsignedInteger('early_minutes')->default(0);
            $table->boolean('incomplete_punches')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_days', function (Blueprint $table): void {
            $table->dropColumn(['early_minutes', 'incomplete_punches']);
        });
        foreach (['attendance_events', 'attendance_days'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropIndex(['attendance_month_id', 'employee_id']);
                $table->dropConstrainedForeignId('attendance_month_id');
                $table->dropConstrainedForeignId('branch_id');
            });
        }
        Schema::dropIfExists('attendance_months');
        Schema::table('work_schedule_days', function (Blueprint $table): void {
            $table->dropColumn(['morning_tolerance_minutes', 'afternoon_tolerance_minutes']);
        });
    }
};
