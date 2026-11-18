<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollImportProvenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_forward_migration_adds_nullable_provenance_without_rewriting_legacy_values(): void
    {
        $batchId = DB::table('import_batches')->insertGetId([
            'company_id' => DB::table('companies')->insertGetId(['code' => 'LEGACY', 'legal_name' => 'Legacy Co']),
            'import_type' => 'SALARY',
            'original_filename' => 'legacy.xlsx',
            'file_checksum' => 'legacy-checksum',
            'status' => 'COMMITTED',
            'total_rows' => 1,
            'accepted_rows' => 1,
            'rejected_rows' => 0,
            'actor_user_id' => DB::table('users')->insertGetId([
                'name' => 'Legacy User', 'email' => 'legacy@example.test', 'password' => bcrypt('password'),
                'created_at' => now(), 'updated_at' => now(),
            ]),
            'created_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_11_18_000002_extend_payroll_import_provenance.php');
        $batch = DB::table('import_batches')->find($batchId);
        $this->assertSame('legacy.xlsx', $batch->original_filename);
        $this->assertSame(1, $batch->total_rows);
        $this->assertNull($batch->confirmed_by_user_id);
        $this->assertNull($batch->confirmed_at);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('import_batches', 'confirmed_at'));
        $this->assertFalse(Schema::hasColumn('payroll_items', 'historical_snapshot_json'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('import_rows', 'employee_id'));
        $this->assertTrue(Schema::hasColumn('payroll_runs', 'source_import_batch_id'));
    }

    public function test_historical_amounts_are_nullable_exact_decimals_and_distinguish_zero_from_missing(): void
    {
        $names = ['historical_saldo_credito_fiscal', 'historical_haber_basico', 'historical_sueldo_basico', 'historical_bono_antiguedad', 'historical_importe_horas_extras', 'historical_bono_produccion', 'historical_otros_bonos', 'historical_importe_dominicales', 'historical_total_ganado', 'historical_descuento_afp', 'historical_descuento_rc_iva', 'historical_otros_descuentos', 'historical_anticipo_sueldo', 'historical_total_descuentos', 'historical_liquido_pagable'];
        $columns = DB::select("SELECT column_name, data_type, numeric_precision, numeric_scale, is_nullable FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'payroll_items' AND column_name LIKE 'historical_%' AND column_name <> 'historical_snapshot_json' ORDER BY column_name");
        $this->assertCount(count($names), $columns);
        foreach ($columns as $column) {
            $this->assertSame('numeric', $column->data_type);
            $this->assertSame(18, (int) $column->numeric_precision);
            $this->assertSame(4, (int) $column->numeric_scale);
            $this->assertSame('YES', $column->is_nullable);
        }

        $this->assertSame([], array_diff($names, array_column(array_map(static fn ($row) => (array) $row, $columns), 'column_name')));

        $companyId = DB::table('companies')->insertGetId([
            'code' => 'HISTORICAL',
            'legal_name' => 'Historical Test Company',
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Historical Test User',
            'email' => 'historical@example.test',
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $employeeId = DB::table('employees')->value('id');
        if ($employeeId === null) {
            $employeeId = DB::table('employees')->insertGetId([
                'company_id' => $companyId,
                'employee_code' => 'EMP-HISTORICAL',
                'document_type' => 'CI',
                'identity_document' => 'HISTORICAL-1',
                'first_name' => 'Historical',
                'first_surname' => 'Test',
                'hire_date' => '2020-01-01',
                'seniority_date' => '2020-01-01',
                'status' => 'ACTIVE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $runId = DB::table('payroll_runs')->insertGetId([
            'period_id' => DB::table('payroll_periods')->insertGetId([
                'company_id' => $companyId,
                'year' => 2026,
                'month' => 1,
                'period_start' => '2026-01-01',
                'period_end' => '2026-01-31',
                'status' => 'OPEN',
            ]),
            'run_version' => 999,
            'status' => 'DRAFT',
            'calculation_config_json' => json_encode([]),
            'generated_by_user_id' => $userId,
            'generated_at' => now(),
        ]);
        $itemId = DB::table('payroll_items')->insertGetId([
            'run_id' => $runId,
            'employee_id' => $employeeId,
            'salary_snapshot' => 0,
            'historical_saldo_credito_fiscal' => 0,
            'historical_haber_basico' => null,
            'currency' => 'BOB',
            'worked_days' => 0,
            'contributed_days' => 0,
            'unjustified_absence_days' => 0,
            'late_distinct_days' => 0,
            'late_discount_equivalent_days' => 0,
            'total_earnings' => 0,
            'total_deductions' => 0,
            'employer_contributions' => 0,
            'net_pay' => 0,
            'snapshot_json' => json_encode([]),
        ]);
        $item = DB::table('payroll_items')->find($itemId);
        $this->assertSame('0.0000', $item->historical_saldo_credito_fiscal);
        $this->assertNull($item->historical_haber_basico);
    }
}
