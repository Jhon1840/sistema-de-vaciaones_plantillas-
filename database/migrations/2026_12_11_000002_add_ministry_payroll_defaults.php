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
            $table->string('ministry_ovt_code', 30)->nullable();
            $table->unique(['company_id', 'ministry_ovt_code']);
        });
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->decimal('ministry_paid_hours', 4, 2)->nullable();
        });

        $latco = DB::table('companies')->where('code', 'LATCO')->value('id');
        if ($latco === null) {
            return;
        }

        foreach (['SCZ' => '1', 'TARIJA' => '2', 'CBBA' => '3', 'LAPAZ' => '4', 'SUCRE' => '5'] as $branch => $code) {
            DB::table('branches')->where(['company_id' => $latco, 'code' => $branch])->update(['ministry_ovt_code' => $code]);
        }
        DB::table('payroll_periods')->where(['company_id' => $latco, 'year' => 2026, 'month' => 11])
            ->update(['ministry_paid_hours' => '8.00']);
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropUnique(['company_id', 'ministry_ovt_code']);
            $table->dropColumn('ministry_ovt_code');
        });
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->dropColumn('ministry_paid_hours');
        });
    }
};
