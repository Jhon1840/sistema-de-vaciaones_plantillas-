<?php

namespace Tests\Feature\Database;

use App\Services\PayrollImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_source_registration_keeps_file_private_and_registers_opaque_path_and_checksum(): void
    {
        Storage::fake('local');
        [$companyId, $userId] = $this->companyAndUser();
        $service = app(PayrollImportService::class);

        $batchId = $service->registerSource($companyId, $userId, '../payroll.xlsx', 'XLSX', 'private source bytes');
        $batch = DB::table('import_batches')->find($batchId);

        $this->assertSame('payroll.xlsx', $batch->original_filename);
        $this->assertSame(hash('sha256', 'private source bytes'), $batch->file_checksum);
        $this->assertSame('local', config('filesystems.default'));
        $this->assertStringStartsWith('payroll-imports/', $batch->storage_path);
        Storage::disk('local')->assertExists($batch->storage_path);
    }

    public function test_confirmation_commits_all_rows_and_preserves_null_zero_and_prior_run(): void
    {
        [$companyId, $userId, $employeeId, $periodId, $batchId, $sourceRowId] = $this->payrollFixture();
        $existingRun = DB::table('payroll_runs')->insertGetId([
            'period_id' => $periodId, 'run_version' => 1, 'status' => 'CLOSED',
            'calculation_config_json' => json_encode([]), 'generated_by_user_id' => $userId, 'generated_at' => now(),
        ]);
        $service = app(PayrollImportService::class);

        $runId = $service->confirm($batchId, $periodId, $userId, [[
            'employee_id' => $employeeId,
            'source_row_id' => $sourceRowId,
            'historical' => ['saldo_credito_fiscal' => '0', 'haber_basico' => null],
            'snapshot' => ['identity_document' => 'ID-1'],
        ]]);

        $run = DB::table('payroll_runs')->find($runId);
        $this->assertSame(2, $run->run_version);
        $this->assertSame($batchId, $run->source_import_batch_id);
        $this->assertSame('CLOSED', DB::table('payroll_runs')->find($existingRun)->status);
        $item = DB::table('payroll_items')->where('run_id', $runId)->first();
        $this->assertSame('0.0000', $item->historical_saldo_credito_fiscal);
        $this->assertNull($item->historical_haber_basico);
        $this->assertSame($sourceRowId, $item->source_import_row_id);
        $this->assertSame('COMMITTED', DB::table('import_batches')->find($batchId)->status);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'payroll_run', 'entity_id' => $runId, 'action' => 'import_confirmed']);
    }

    public function test_confirmation_rolls_back_run_batch_rows_and_audit_when_row_is_invalid(): void
    {
        [$companyId, $userId, $employeeId, $periodId, $batchId, $sourceRowId] = $this->payrollFixture();
        $otherCompanyEmployee = DB::table('employees')->insertGetId([
            'company_id' => DB::table('companies')->insertGetId(['code' => 'OTHER', 'legal_name' => 'Other Co']),
            'employee_code' => 'OTHER-1', 'document_type' => 'CI', 'identity_document' => 'OTHER-ID',
            'first_name' => 'Other', 'first_surname' => 'Employee', 'hire_date' => '2020-01-01',
            'seniority_date' => '2020-01-01', 'status' => 'ACTIVE',
        ]);
        $otherSourceRowId = DB::table('import_rows')->insertGetId([
            'batch_id' => $batchId, 'row_number' => 2, 'row_data_json' => '{}', 'status' => 'VALIDATED',
        ]);

        try {
            app(PayrollImportService::class)->confirm($batchId, $periodId, $userId, [
                ['employee_id' => $employeeId, 'source_row_id' => $sourceRowId],
                ['employee_id' => $otherCompanyEmployee, 'source_row_id' => $otherSourceRowId],
            ]);
            $this->fail('Confirmation should reject a row belonging to another company.');
        } catch (ValidationException) {
            $this->assertSame(0, DB::table('payroll_runs')->where('period_id', $periodId)->count());
            $this->assertSame('VALIDATED', DB::table('import_batches')->find($batchId)->status);
            $this->assertSame(0, DB::table('audit_logs')->count());
            $this->assertSame('VALIDATED', DB::table('import_rows')->find($sourceRowId)->status);
        }
    }

    private function companyAndUser(): array
    {
        $companyId = DB::table('companies')->insertGetId(['code' => 'ACME', 'legal_name' => 'Acme Payroll']);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Payroll Admin', 'email' => 'payroll@example.test', 'password' => bcrypt('password'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$companyId, $userId];
    }

    private function payrollFixture(): array
    {
        [$companyId, $userId] = $this->companyAndUser();
        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $companyId, 'employee_code' => 'EMP-1', 'document_type' => 'CI',
            'identity_document' => 'ID-1', 'first_name' => 'Test', 'first_surname' => 'Employee',
            'hire_date' => '2020-01-01', 'seniority_date' => '2020-01-01', 'status' => 'ACTIVE',
        ]);
        $periodId = DB::table('payroll_periods')->insertGetId([
            'company_id' => $companyId, 'year' => 2026, 'month' => 1, 'period_start' => '2026-01-01',
            'period_end' => '2026-01-31', 'status' => 'OPEN',
        ]);
        $batchId = DB::table('import_batches')->insertGetId([
            'company_id' => $companyId, 'import_type' => 'SALARY', 'original_filename' => 'payroll.xlsx',
            'file_checksum' => str_repeat('a', 64), 'storage_path' => 'private/source', 'status' => 'VALIDATED',
            'total_rows' => 1, 'accepted_rows' => 1, 'rejected_rows' => 0, 'actor_user_id' => $userId,
            'created_at' => now(),
        ]);
        $sourceRowId = DB::table('import_rows')->insertGetId([
            'batch_id' => $batchId, 'row_number' => 1, 'external_key' => 'ID-1',
            'row_data_json' => json_encode(['identity' => 'ID-1']), 'status' => 'VALIDATED',
        ]);

        return [$companyId, $userId, $employeeId, $periodId, $batchId, $sourceRowId];
    }
}
