<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('period_id');
            $table->bigInteger('employee_id');
            $table->bigInteger('concept_id');
            $table->decimal('amount', 18, 2);
            $table->text('memo')->nullable();
            $table->string('state', 30);
            $table->bigInteger('created_by_user_id');
            $table->bigInteger('approved_by_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
    }
};
