<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->foreignId('payroll_period_id')->nullable()->constrained('payroll_periods')->restrictOnDelete();
            $table->index(['payroll_period_id', 'import_type', 'status', 'id'], 'import_batches_period_type_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->dropIndex('import_batches_period_type_status_index');
            $table->dropConstrainedForeignId('payroll_period_id');
        });
    }
};
