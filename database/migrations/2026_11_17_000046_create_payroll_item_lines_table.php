<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_item_lines', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('payroll_item_id');
            $table->bigInteger('concept_id');
            $table->bigInteger('concept_rule_id')->nullable();
            $table->string('concept_code_snapshot', 45);
            $table->string('concept_label_snapshot', 140);
            $table->decimal('quantity', 12, 4)->default(1);
            $table->decimal('unit_rate', 18, 4)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('source_type', 40)->nullable();
            $table->bigInteger('source_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_item_lines');
    }
};
