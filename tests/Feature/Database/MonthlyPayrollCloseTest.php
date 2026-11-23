<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyPayrollCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_closes_latest_version_and_exports_the_saved_payroll(): void
    {
        $admin = $this->administrativeUser();
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $branch = DB::table('branches')->insertGetId([
            'company_id' => $company, 'code' => 'SCZ', 'name' => 'Santa Cruz',
        ]);
        $anotherBranch = DB::table('branches')->insertGetId([
            'company_id' => $company, 'code' => 'LPZ', 'name' => 'La Paz',
        ]);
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
            'snapshot_json' => json_encode(['branch_id' => $branch, 'branch' => 'SCZ', 'full_name' => 'Nombre Original', 'identity_document' => '001', 'hire_date' => '2020-01-01']),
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

        $report = $this->get("/admin/payroll/{$latest}/report?branch={$branch}")->assertOk()->assertDownload('planilla-2026-06-v2.csv')->streamedContent();
        $this->assertStringContainsString('Nombre Original', $report);
        $this->assertStringContainsString('10.2500', $report);
        $this->assertStringNotContainsString('Nombre Original', $this->get("/admin/payroll/{$latest}/report?branch={$anotherBranch}")->assertOk()->streamedContent());
    }

    public function test_payroll_routes_reject_other_company_records_and_foreign_branch_filters(): void
    {
        $admin = $this->administrativeUser();
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        $otherCompany = DB::table('companies')->insertGetId(['code' => 'OTHER', 'legal_name' => 'Other company']);
        config(['workforce.company_code' => 'LATCO']);
        $period = DB::table('payroll_periods')->insertGetId([
            'company_id' => $otherCompany, 'year' => 2026, 'month' => 7,
            'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'status' => 'OPEN',
        ]);
        $run = $this->runId($period, $admin->id, 1);
        $foreignBranch = DB::table('branches')->insertGetId([
            'company_id' => $otherCompany, 'code' => 'OTH', 'name' => 'Other branch',
        ]);

        $this->actingAs($admin);
        $this->get('/admin/payroll')->assertInertia(fn (Assert $page) => $page
            ->component('admin/MonthlyPayroll')
            ->has('runs', 0)
            ->has('branches', 0));
        $this->post("/admin/payroll/{$period}/close", ['run_id' => $run])->assertNotFound();
        $this->assertDatabaseHas('payroll_periods', ['id' => $period, 'company_id' => $otherCompany, 'status' => 'OPEN']);
        $this->get("/admin/payroll/{$run}/report")->assertNotFound();

        $operatingPeriod = DB::table('payroll_periods')->insertGetId([
            'company_id' => $company, 'year' => 2026, 'month' => 8,
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'status' => 'OPEN',
        ]);
        $operatingRun = $this->runId($operatingPeriod, $admin->id, 1);
        $this->get("/admin/payroll/{$operatingRun}/report?branch={$foreignBranch}")
            ->assertRedirect()->assertSessionHasErrors('branch');
    }

    private function runId(int $period, int $actor, int $version): int
    {
        return DB::table('payroll_runs')->insertGetId([
            'period_id' => $period, 'run_version' => $version, 'status' => 'DRAFT',
            'calculation_config_json' => '{}', 'generated_by_user_id' => $actor, 'generated_at' => now(),
        ]);
    }
}
