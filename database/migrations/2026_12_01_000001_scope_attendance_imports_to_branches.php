<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_months', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->dropUnique(['company_id', 'month_start']);
            $table->unique(['company_id', 'month_start', 'branch_id']);
        });
        DB::statement('CREATE UNIQUE INDEX attendance_months_company_month_legacy_unique ON attendance_months (company_id, month_start) WHERE branch_id IS NULL');
    }

    public function down(): void
    {
        Schema::table('attendance_months', function (Blueprint $table): void {
            $table->unique(['company_id', 'month_start']);
            $table->dropUnique(['company_id', 'month_start', 'branch_id']);
        });
        DB::statement('DROP INDEX attendance_months_company_month_legacy_unique');
        Schema::table('attendance_months', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
