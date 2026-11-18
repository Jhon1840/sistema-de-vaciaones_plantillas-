<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_report_export_totals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('export_id');
            $table->string('control_code', 60);
            $table->decimal('expected_amount', 18, 2);
            $table->decimal('exported_amount', 18, 2);
            $table->decimal('difference', 18, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_report_export_totals');
    }
};
