<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('non_working_days', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('company_id');
            $table->bigInteger('branch_id')->nullable();
            $table->date('calendar_date');
            $table->string('label', 160);
            $table->string('day_type', 35);
            $table->boolean('affects_vacation')->default(true);
            $table->boolean('affects_attendance')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('non_working_days');
    }
};
