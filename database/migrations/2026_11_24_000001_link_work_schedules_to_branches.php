<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->foreignId('work_schedule_id')->nullable()->index()->constrained()->nullOnDelete();
        });

        // Link calendars created by the workbook importer before branches had a schedule field.
        foreach (['SCZ' => 'Santa Cruz', 'LAPAZ' => 'La Paz', 'CBBA' => 'Cochabamba', 'SUCRE' => 'Sucre', 'TARIJA' => 'Tarija'] as $branchCode => $branchName) {
            $scheduleCode = 'LEAVE-'.strtoupper(substr(hash('sha256', $branchName), 0, 20));
            DB::update(
                'update branches set work_schedule_id = s.id
                 from work_schedules as s
                 where branches.company_id = s.company_id and branches.code = ? and s.code = ?',
                [$branchCode, $scheduleCode],
            );
        }
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('work_schedule_id');
        });
    }
};
