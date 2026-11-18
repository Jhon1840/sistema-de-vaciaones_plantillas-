<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('payroll_runs')
            ->select('period_id', 'run_version')
            ->groupBy('period_id', 'run_version')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicates) {
            throw new RuntimeException('Cannot enforce payroll run versions: duplicate period/version pairs exist. Resolve duplicates without rewriting historical runs, then retry.');
        }

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->unique(['period_id', 'run_version'], 'payroll_runs_period_version_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropUnique('payroll_runs_period_version_unique');
        });
    }
};
