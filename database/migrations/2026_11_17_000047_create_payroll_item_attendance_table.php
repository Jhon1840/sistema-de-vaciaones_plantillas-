<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_item_attendance', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('payroll_item_id');
            $table->bigInteger('attendance_day_id');
            $table->boolean('counted_as_late')->default(false);
            $table->boolean('counted_as_absence')->default(false);
            $table->text('decision_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_item_attendance');
    }
};
