<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonthlyPayrollCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_closes_latest_version_and_exports_the_saved_payroll(): void
    {
        $admin = $this->administrativeUser();
        $company = DB::table('companies')->insertGetId(['code' => 'TEST', 'legal_name' => 'Test company']);
        $period = DB::table('payroll_periods')->insertGetId([
            'company_id' => $company, 'year' => 2026, 'month' => 6,
            'period_start' => '2026-06-01', 'period_end' => '2026-06-30', 'status' => 'OPEN',
        ]);
        $older = $this->runId($period, $admin->id, 1);
        $latest = $this->runId($period, $admin->id, 2);
        $employee = DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => 'TEST', 'document_type' => 'CI',
            'identity_document' => '001', 'first_name' => 'Test', 'first_surname' => 'Employee',
            'hire_date' => '2020-01-01', 'seniority_date' => '2020-01-01', 'status' => 'ACTIVE',
        ]);
        DB::table('payroll_items')->insert([
            'run_id' => $latest, 'employee_id' => $employee, 'salary_snapshot' => '10.25',
            'total_earnings' => '10.25', 'total_deductions' => '0', 'employer_contributions' => '0', 'net_pay' => '10.25',
            'snapshot_json' => json_encode(['branch_id' => 7, 'branch' => 'SCZ', 'full_name' => 'Nombre Original', 'identity_document' => '001', 'hire_date' => '2020-01-01']),
            'historical_liquido_pagable' => '10.2500',
        ]);

        $this->actingAs($admin);
        $this->post("/admin/payroll/{$period}/close", ['run_id' => $older])->assertSessionHasErrors('run_id');
        $this->assertDatabaseHas('payroll_periods', ['id' => $period, 'status' => 'OPEN']);
        $this->post("/admin/payroll/{$period}/close", ['run_id' => $latest])->assertSessionHasNoErrors()->assertRedirect('/admin/payroll');
        $this->assertDatabaseHas('payroll_periods', ['id' => $period, 'status' => 'CLOSED', 'closed_by_user_id' => $admin->id]);
        $this->assertDatabaseHas('payroll_runs', ['id' => $latest, 'status' => 'CLOSED']);
        $this->assertDatabaseHas('payroll_runs', ['id' => $older, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'payroll_period', 'entity_id' => $period, 'action' => 'close']);

        $report = $this->get("/admin/payroll/{$latest}/report?branch=7")->assertOk()->assertDownload('planilla-2026-06-v2.csv')->streamedContent();
        $this->assertStringContainsString('Nombre Original', $report);
        $this->assertStringContainsString('10.2500', $report);
        $this->assertStringNotContainsString('Nombre Original', $this->get("/admin/payroll/{$latest}/report?branch=8")->assertOk()->streamedContent());
    }

    private function runId(int $period, int $actor, int $version): int
    {
        return DB::table('payroll_runs')->insertGetId([
            'period_id' => $period, 'run_version' => $version, 'status' => 'DRAFT',
            'calculation_config_json' => '{}', 'generated_by_user_id' => $actor, 'generated_at' => now(),
        ]);
    }
}
