<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_rate_versions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('obligation_type_id');
            $table->string('insured_type_code', 60)->default('ALL');
            $table->integer('version_number');
            $table->string('calculation_method', 35);
            $table->decimal('rate', 12, 8)->nullable();
            $table->decimal('minimum_base', 18, 2)->nullable();
            $table->decimal('maximum_base', 18, 2)->nullable();
            $table->jsonb('parameters_json');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->bigInteger('approved_by_user_id')->nullable();
            $table->dateTime('approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_rate_versions');
    }
};
