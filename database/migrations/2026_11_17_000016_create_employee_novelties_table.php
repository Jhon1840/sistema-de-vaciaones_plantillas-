<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_novelties', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->bigInteger('institution_id')->nullable();
            $table->bigInteger('official_catalog_value_id')->nullable();
            $table->string('novelty_type', 40);
            $table->date('effective_date');
            $table->string('source_type', 45)->nullable();
            $table->bigInteger('source_id')->nullable();
            $table->string('status', 25);
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_novelties');
    }
};
