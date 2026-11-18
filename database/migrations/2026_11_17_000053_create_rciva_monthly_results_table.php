<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rciva_monthly_results', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('payroll_item_id');
            $table->bigInteger('legal_rate_version_id')->nullable();
            $table->bigInteger('f110_submission_id')->nullable();
            $table->decimal('taxable_base', 18, 2)->default(0);
            $table->decimal('calculated_tax', 18, 2)->default(0);
            $table->decimal('previous_credit_balance', 18, 2)->default(0);
            $table->decimal('recognized_credit', 18, 2)->default(0);
            $table->decimal('applied_credit', 18, 2)->default(0);
            $table->decimal('tax_withheld', 18, 2)->default(0);
            $table->decimal('ending_credit_balance', 18, 2)->default(0);
            $table->jsonb('snapshot_json');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rciva_monthly_results');
    }
};
