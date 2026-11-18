<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('period_id');
            $table->integer('run_version');
            $table->string('status', 30);
            $table->jsonb('calculation_config_json');
            $table->bigInteger('generated_by_user_id');
            $table->dateTime('generated_at');
            $table->bigInteger('approved_by_user_id')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_runs');
    }
};
