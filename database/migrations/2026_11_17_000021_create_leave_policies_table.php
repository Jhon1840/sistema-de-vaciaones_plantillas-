<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_policies', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('company_id');
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('grant_method', 35)->default('ANNIVERSARY');
            $table->boolean('allow_negative_balance')->default(false);
            $table->string('carryover_rule', 40)->default('PENDING_VALIDATION');
            $table->string('feb29_rule', 40)->default('PENDING_VALIDATION');
            $table->boolean('active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_policies');
    }
};
