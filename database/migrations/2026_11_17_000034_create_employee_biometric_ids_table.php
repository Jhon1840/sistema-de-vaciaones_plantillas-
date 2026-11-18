<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_biometric_ids', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->bigInteger('device_id')->nullable();
            $table->string('external_code', 80);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->index(['external_code', 'valid_from'], 'employee_biometric_ids_external_code_valid_from_index');
            $table->index(['employee_id', 'valid_from'], 'employee_biometric_ids_employee_id_valid_from_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_biometric_ids');
    }
};
