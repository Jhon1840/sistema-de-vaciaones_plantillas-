<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_report_exports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('payroll_run_id');
            $table->bigInteger('report_definition_id');
            $table->bigInteger('template_version_id');
            $table->bigInteger('requested_by_user_id');
            $table->jsonb('filter_snapshot_json');
            $table->integer('export_version')->default(1);
            $table->string('filters_checksum', 80);
            $table->string('status', 25);
            $table->integer('row_count')->default(0);
            $table->string('storage_disk', 50)->nullable();
            $table->string('storage_path', 500)->nullable();
            $table->string('file_checksum', 80)->nullable();
            $table->dateTime('generated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_report_exports');
    }
};
