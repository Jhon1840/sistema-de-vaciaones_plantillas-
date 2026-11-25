<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\AdminAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class WorkforceDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || config('workforce.company_code') !== 'DEMO-IMPORT') {
            throw new RuntimeException('Use el entorno local con WORKFORCE_COMPANY_CODE=DEMO-IMPORT.');
        }

        DB::transaction(function (): void {
            $admin = User::firstOrCreate(['email' => 'admin@example.test'], [
                'name' => 'Administrador de demostración',
                'password' => 'password',
                'active' => true,
            ]);
            if ($admin->wasRecentlyCreated) {
                $admin->markEmailAsVerified();
            }
            DB::table('role_user')->insertOrIgnore([
                'role_id' => app(AdminAccess::class)->adminRole(),
                'user_id' => $admin->id,
            ]);
            DB::table('companies')->insertOrIgnore([
                'code' => 'DEMO-IMPORT', 'legal_name' => 'Empresa de demostración', 'timezone' => 'America/La_Paz',
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

            config([
                'workforce.talent_email' => 'talento@example.test',
                'workforce.talent_password' => 'talento-demo-2026',
            ]);
            $this->call(LeaveModuleSeeder::class);

            $companyId = DB::table('companies')->where('code', 'DEMO-IMPORT')->lockForUpdate()->soleValue('id');
            $today = now('America/La_Paz');
            $date = $today->toDateString();
            foreach ([
                ['DEMO-001', 'LP', 'La Paz', 'Luna', 'Elena'],
                ['DEMO-002', 'SC', 'Santa Cruz', 'Rojas', 'Mateo'],
            ] as [$code, $branchCode, $branchName, $surname, $name]) {
                $branch = $this->seedRecord('branches', ['company_id' => $companyId, 'code' => $branchCode], [
                    'name' => $branchName, 'active' => true,
                ]);
                $position = $this->seedRecord('positions', ['company_id' => $companyId, 'code' => 'DEMO'], [
                    'name' => 'Analista',
                ]);
                $employee = $this->seedRecord('employees', ['company_id' => $companyId, 'employee_code' => $code], [
                    'document_type' => 'CI', 'identity_document' => $code, 'first_name' => $name,
                    'first_surname' => $surname, 'hire_date' => '2024-01-01',
                    'seniority_date' => '2024-01-01', 'status' => 'ACTIVE',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('employee_profiles')->insertOrIgnore([
                    'employee_id' => $employee, 'full_name' => "$surname $name", 'branch_id' => $branch, 'position_id' => $position,
                ]);
                DB::table('vacation_ledger')->insertOrIgnore([
                    'employee_id' => $employee, 'entry_date' => $date, 'recorded_at' => now(),
                    'entry_type' => 'MANUAL_ADJUSTMENT', 'delta_days' => '15.00', 'note' => 'Saldo de demostración',
                    'source_key' => 'workforce-demo:'.$code,
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $values
     */
    private function seedRecord(string $table, array $key, array $values): int
    {
        return (int) (DB::table($table)->where($key)->value('id') ?? DB::table($table)->insertGetId($key + $values));
    }
}
