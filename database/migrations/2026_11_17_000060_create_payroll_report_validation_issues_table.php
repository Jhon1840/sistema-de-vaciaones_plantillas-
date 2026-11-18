<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_report_validation_issues', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('export_id');
            $table->bigInteger('export_row_id')->nullable();
            $table->string('severity', 12);
            $table->string('field_key', 100)->nullable();
            $table->string('issue_code', 60);
            $table->text('message');
            $table->dateTime('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_report_validation_issues');
    }
};
