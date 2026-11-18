<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_history', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->bigInteger('contract_id')->nullable();
            $table->decimal('base_salary', 18, 2);
            $table->char('currency', 3)->default('BOB');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->bigInteger('approved_by_user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_history');
    }
};
