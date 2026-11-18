<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_obligation_types', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('institution_id')->nullable();
            $table->string('code', 60);
            $table->string('name', 180);
            $table->string('obligation_group', 35);
            $table->string('liable_party', 25);
            $table->bigInteger('payroll_concept_id')->nullable();
            $table->boolean('active')->default(true);
            $table->unique(['code'], 'legal_obligation_types_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_obligation_types');
    }
};
