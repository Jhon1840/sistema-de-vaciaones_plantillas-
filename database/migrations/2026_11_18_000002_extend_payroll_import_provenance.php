<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('source_uploaded_at')->nullable();
            $table->string('source_format', 20)->nullable();
            $table->string('source_sheet', 100)->nullable();
            $table->string('schema_version', 30)->nullable();
            $table->integer('valid_rows')->nullable();
            $table->integer('imported_rows')->nullable();
            $table->text('error_message')->nullable();
        });

        Schema::table('import_rows', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->timestampTz('processed_at')->nullable();
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->foreignId('source_import_batch_id')->nullable()->constrained('import_batches')->restrictOnDelete();
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->foreignId('source_import_row_id')->nullable()->constrained('import_rows')->restrictOnDelete();
            $table->decimal('historical_saldo_credito_fiscal', 18, 4)->nullable();
            $table->decimal('historical_haber_basico', 18, 4)->nullable();
            $table->decimal('historical_sueldo_basico', 18, 4)->nullable();
            $table->decimal('historical_bono_antiguedad', 18, 4)->nullable();
            $table->decimal('historical_importe_horas_extras', 18, 4)->nullable();
            $table->decimal('historical_bono_produccion', 18, 4)->nullable();
            $table->decimal('historical_otros_bonos', 18, 4)->nullable();
            $table->decimal('historical_importe_dominicales', 18, 4)->nullable();
            $table->decimal('historical_total_ganado', 18, 4)->nullable();
            $table->decimal('historical_descuento_afp', 18, 4)->nullable();
            $table->decimal('historical_descuento_rc_iva', 18, 4)->nullable();
            $table->decimal('historical_otros_descuentos', 18, 4)->nullable();
            $table->decimal('historical_anticipo_sueldo', 18, 4)->nullable();
            $table->decimal('historical_total_descuentos', 18, 4)->nullable();
            $table->decimal('historical_liquido_pagable', 18, 4)->nullable();
            $table->jsonb('historical_snapshot_json')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropForeign(['source_import_row_id']);
            $table->dropColumn(['source_import_row_id', 'historical_saldo_credito_fiscal', 'historical_haber_basico', 'historical_sueldo_basico', 'historical_bono_antiguedad', 'historical_importe_horas_extras', 'historical_bono_produccion', 'historical_otros_bonos', 'historical_importe_dominicales', 'historical_total_ganado', 'historical_descuento_afp', 'historical_descuento_rc_iva', 'historical_otros_descuentos', 'historical_anticipo_sueldo', 'historical_total_descuentos', 'historical_liquido_pagable', 'historical_snapshot_json']);
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropForeign(['source_import_batch_id']);
            $table->dropColumn('source_import_batch_id');
        });

        Schema::table('import_rows', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropColumn(['employee_id', 'processed_at']);
        });

        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropForeign(['confirmed_by_user_id']);
            $table->dropColumn(['confirmed_by_user_id', 'started_at', 'confirmed_at', 'finished_at', 'source_uploaded_at', 'source_format', 'source_sheet', 'schema_version', 'valid_rows', 'imported_rows', 'error_message']);
        });
    }
};
