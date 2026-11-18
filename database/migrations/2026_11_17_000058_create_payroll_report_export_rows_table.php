<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_report_export_rows', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('export_id');
            $table->bigInteger('payroll_item_id')->nullable();
            $table->integer('row_number');
            $table->jsonb('row_data_json');
            $table->string('row_checksum', 80)->nullable();
            $table->string('status', 25);
            $table->unique(['export_id', 'row_number'], 'payroll_report_export_rows_export_id_row_number_unique');
            $table->index(['payroll_item_id'], 'payroll_report_export_rows_payroll_item_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_report_export_rows');
    }
};
