<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_template_fields', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('template_version_id');
            $table->integer('column_order');
            $table->string('target_field', 100);
            $table->string('source_key', 120);
            $table->string('data_type', 30);
            $table->boolean('required')->default(false);
            $table->jsonb('options_json')->nullable();
            $table->unique(['template_version_id', 'column_order'], 'report_template_fields_template_version_id_column_order_unique');
            $table->unique(['template_version_id', 'target_field'], 'report_template_fields_template_version_id_target_field_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_template_fields');
    }
};
