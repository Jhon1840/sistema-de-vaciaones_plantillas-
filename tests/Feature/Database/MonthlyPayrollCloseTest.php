<?php

namespace Tests\Feature\Database;

use App\Services\PayrollImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MonthlyPayrollCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_closes_latest_version_and_exports_the_saved_payroll(): void
    {
        $admin = $this->administrativeUser();
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        Storage::fake('local');
        $period = DB::table('payroll_periods')->insertGetId([
            'company_id' => $company, 'year' => 2026, 'month' => 6,
            'period_start' => '2026-06-01', 'period_end' => '2026-06-30', 'status' => 'OPEN',
        ]);
        $older = $this->runId($period, $admin->id, 1);
        $contents = 'original payroll workbook';
        $batch = app(PayrollImportService::class)->registerSource($company, $admin->id, 'planilla.xlsx', 'xlsx', $contents);
        $latest = $this->runId($period, $admin->id, 2, $batch);
        $employee = DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => 'TEST', 'document_type' => 'CI',
            'first_name' => 'Test', 'first_surname' => 'Employee', 'status' => 'ACTIVE',
        ]);
        DB::table('payroll_items')->insert([
            'run_id' => $latest, 'employee_id' => $employee, 'salary_snapshot' => '10.25',
            'total_earnings' => '10.25', 'total_deductions' => '0', 'employer_contributions' => '0', 'net_pay' => '10.25',
            'snapshot_json' => '{}',
        ]);

        $this->actingAs($admin);
        $this->post("/admin/payroll/{$period}/close", ['run_id' => $older])->assertSessionHasErrors('run_id');
        $this->assertDatabaseHas('payroll_periods', ['id' => $period, 'status' => 'OPEN']);
        $this->post("/admin/payroll/{$period}/close", ['run_id' => $latest])->assertSessionHasNoErrors()->assertRedirect('/admin/payroll');
        $this->assertDatabaseHas('payroll_periods', ['id' => $period, 'status' => 'CLOSED', 'closed_by_user_id' => $admin->id]);
        $this->assertDatabaseHas('payroll_runs', ['id' => $latest, 'status' => 'CLOSED']);
        $this->assertDatabaseHas('payroll_runs', ['id' => $older, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'payroll_period', 'entity_id' => $period, 'action' => 'close']);

        $report = $this->get("/admin/payroll/{$latest}/report")->assertOk()->assertDownload('planilla.xlsx');
        $report->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertSame($contents, $report->streamedContent());
        $this->get("/admin/payroll/{$latest}/report?branch=1")->assertSessionHasErrors('branch');
        $this->get("/admin/payroll/{$older}/report")->assertNotFound();
    }

    public function test_payroll_routes_reject_other_company_records(): void
    {
        $admin = $this->administrativeUser();
        Storage::fake('local');
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Test company']);
        $otherCompany = DB::table('companies')->insertGetId(['code' => 'OTHER', 'legal_name' => 'Other company']);
        config(['workforce.company_code' => 'LATCO']);
        $period = DB::table('payroll_periods')->insertGetId([
            'company_id' => $otherCompany, 'year' => 2026, 'month' => 7,
            'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'status' => 'OPEN',
        ]);
        $batch = app(PayrollImportService::class)->registerSource($otherCompany, $admin->id, 'other.xlsx', 'xlsx', 'other company workbook');
        $run = $this->runId($period, $admin->id, 1, $batch);

        $this->actingAs($admin);
        $this->get('/admin/payroll')->assertOk()->assertViewIs('admin.monthly-payroll')
            ->assertSee('Todav')
            ->assertDontSee('Other branch');
        $this->post("/admin/payroll/{$period}/close", ['run_id' => $run])->assertNotFound();
        $this->assertDatabaseHas('payroll_periods', ['id' => $period, 'company_id' => $otherCompany, 'status' => 'OPEN']);
        $this->get("/admin/payroll/{$run}")->assertNotFound();
        $this->get("/admin/payroll/{$run}/report")->assertNotFound();
    }

    private function runId(int $period, int $actor, int $version, ?int $batch = null): int
    {
        return DB::table('payroll_runs')->insertGetId([
            'period_id' => $period, 'run_version' => $version, 'status' => 'DRAFT',
            'source_import_batch_id' => $batch, 'calculation_config_json' => '{}', 'generated_by_user_id' => $actor, 'generated_at' => now(),
        ]);
    }
}
