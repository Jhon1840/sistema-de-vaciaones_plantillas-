<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_contributions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('payroll_item_id');
            $table->bigInteger('obligation_type_id');
            $table->bigInteger('rate_version_id');
            $table->bigInteger('payroll_item_line_id')->nullable();
            $table->string('component_key', 40)->default('MAIN');
            $table->string('liable_party', 25);
            $table->decimal('calculation_base', 18, 2);
            $table->decimal('applied_rate', 12, 8)->nullable();
            $table->decimal('amount', 18, 2);
            $table->jsonb('calculation_snapshot_json')->nullable();
            $table->unique(['payroll_item_id', 'obligation_type_id', 'component_key'], 'payroll_contributions_payroll_item_id_obligation_type__5c1e692e');
            $table->index(['rate_version_id'], 'payroll_contributions_rate_version_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_contributions');
    }
};
