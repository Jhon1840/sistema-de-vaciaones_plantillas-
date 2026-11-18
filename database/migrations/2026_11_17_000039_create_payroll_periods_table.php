<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('company_id');
            $table->integer('year');
            $table->integer('month');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 30);
            $table->dateTime('closed_at')->nullable();
            $table->bigInteger('closed_by_user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_periods');
    }
};
