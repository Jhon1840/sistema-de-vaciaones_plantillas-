<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vacation_entitlement_tiers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('policy_id');
            $table->integer('min_completed_years');
            $table->integer('max_completed_years')->nullable();
            $table->decimal('annual_days', 10, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacation_entitlement_tiers');
    }
};
