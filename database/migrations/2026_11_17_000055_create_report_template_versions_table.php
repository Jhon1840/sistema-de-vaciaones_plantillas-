<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_template_versions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('report_definition_id');
            $table->string('version_code', 50);
            $table->string('output_format', 12);
            $table->string('source_reference', 255)->nullable();
            $table->jsonb('schema_json');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('validation_status', 25);
            $table->bigInteger('approved_by_user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_template_versions');
    }
};
