<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_concept_rules', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('concept_id');
            $table->integer('version_number');
            $table->string('calculation_method', 35);
            $table->jsonb('config_json');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_concept_rules');
    }
};
