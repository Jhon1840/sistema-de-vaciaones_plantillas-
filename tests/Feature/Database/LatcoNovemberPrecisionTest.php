<?php

namespace Tests\Feature\Database;

use App\Services\GeneratedPayrollWorkbook;
use App\Services\PayrollCalculation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class LatcoNovemberPrecisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_closed_snapshot_and_download_match_the_approved_workbook(): void
    {
        $source = resource_path('excel/planilla-2026-11.xlsx');
        $manual = resource_path('excel/PLANILLA NOVIEMBRE-2026 (1).xlsx');
        if (! is_file($source) || ! is_file($manual)) {
            $this->markTestSkipped('Requiere los dos archivos privados del cierre de noviembre.');
        }
        $admin = $this->administrativeUser();
        $this->actingAs($admin);
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);
        $period = DB::table('payroll_periods')->insertGetId(['company_id' => $company, 'year' => 2026, 'month' => 11,
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'CLOSED']);
        $run = DB::table('payroll_runs')->insertGetId(['period_id' => $period, 'run_version' => 2, 'status' => 'CLOSED',
            'closed_at' => now(), 'generated_at' => now(), 'generated_by_user_id' => $admin->id,
            'calculation_config_json' => '{"origin":"live","attendance":{}}']);
        foreach (array_slice($this->rows($source), 1, 66) as $values) {
            $cells = array_combine(array_keys(GeneratedPayrollWorkbook::COLUMNS), array_pad($values, 37, null));
            $cells = array_map(fn ($value) => is_numeric($value) ? (string) $value : $value, $cells);
            foreach (['hire_date', 'birth_date', 'change_date'] as $field) {
                $cells[$field] = null;
            }
            $employee = DB::table('employees')->insertGetId(['company_id' => $company, 'employee_code' => $cells['code'],
                'document_type' => 'CI', 'first_name' => 'Test', 'first_surname' => 'Test', 'status' => 'ACTIVE', 'hire_date' => '2020-01-01']);
            DB::table('employee_profiles')->insert(['employee_id' => $employee, 'reported_salary' => $cells['salary']]);
            DB::table('payroll_items')->insert(['run_id' => $run, 'employee_id' => $employee,
                'salary_snapshot' => $cells['salary'], 'total_earnings' => $cells['gross'], 'total_deductions' => $cells['deductions'],
                'net_pay' => $cells['net'], 'snapshot_json' => json_encode(['cells' => $cells, 'inputs' => []], JSON_THROW_ON_ERROR)]);
        }
        $migration = require database_path('migrations/2026_12_08_000001_reconcile_latco_november_precision.php');
        // Force a discrepancy in the final item after earlier rows would have been corrected.
        $last = DB::table('payroll_items')->where('run_id', $run)->orderByDesc('id')->first();
        DB::table('payroll_items')->where('id', $last->id)->update(['net_pay' => '1.00']);
        $original = DB::table('payroll_items')->where('run_id', $run)->orderBy('id')->get()->toJson();
        try {
            $migration->up();
            $this->fail('Expected a mismatch in the closed item.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('net_pay', $exception->getMessage());
        }
        $this->assertSame($original, DB::table('payroll_items')->where('run_id', $run)->orderBy('id')->get()->toJson());
        DB::table('payroll_items')->where('id', $last->id)->update(['net_pay' => $last->net_pay]);
        $migration->up();
        $snapshot = DB::table('payroll_items')->where('run_id', $run)->orderBy('id')->get()->toJson();
        $migration->up();
        $this->assertSame($snapshot, DB::table('payroll_items')->where('run_id', $run)->orderBy('id')->get()->toJson());
        $this->assertSame(10, DB::table('employee_profiles')->whereRaw('reported_salary <> round(reported_salary, 2)')->count());
        $download = $this->get('/admin/payroll/month/2026-11/report')->assertOk()->assertDownload('planilla-2026-11.xlsx');
        $export = $this->rows($download->baseResponse->getFile()->getPathname());
        $approved = [];
        foreach ($this->rows($manual) as $values) {
            if (is_numeric($values[0] ?? null) && isset($values[2], $values[32])) {
                $approved[(string) $values[2]] = $values;
            }
        }
        $this->assertCount(66, $approved);
        $this->assertCount(68, $export);
        $visibleNet = BigDecimal::zero();
        foreach (array_slice($export, 1, 66) as $row) {
            $expected = $approved[(string) $row[4]];
            foreach ([17 => 15, 19 => 17, 28 => 26, 29 => 27, 31 => 29, 34 => 31, 35 => 32] as $out => $in) {
                $this->assertEqualsWithDelta($expected[$in], $row[$out], 0.0000001);
            }
            // Check that prospective calculations use the applicable rate and balance payable cents.
            $rate = in_array((string) $row[1], ['17', '56'], true) ? '2.71' : '12.71';
            $calculated = app(PayrollCalculation::class)->calculate((string) $row[17], (string) $row[18], [
                'other_bonuses' => (string) $row[25], 'absence_discount' => (string) $row[31],
                'advance' => (string) $row[33],
            ], (string) round((float) $expected[19] / 99), $rate, 0, 0, 30, true);
            $this->assertEqualsWithDelta($expected[27], (float) $calculated['afp'], 0.011);
            $this->assertSame($calculated['net'], (string) BigDecimal::of($calculated['gross'])->minus($calculated['deductions']));
            $visibleNet = $visibleNet->plus(BigDecimal::of((string) $row[35])->toScale(2, RoundingMode::HalfUp));
        }
        $this->assertSame('532905.83', (string) $visibleNet);
        foreach ([28 => '650674.76', 34 => '117768.95', 35 => '532905.81'] as $index => $expected) {
            $this->assertSame($expected, number_format($export[67][$index], 2, '.', ''));
        }
    }

    private function rows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        try {
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(fn ($cell) => $cell instanceof \OpenSpout\Common\Entity\Cell\FormulaCell
                        ? $cell->getComputedValue() : $cell->getValue(), $row->getCells());
                }
                break;
            }

            return $rows;
        } finally {
            $reader->close();
        }
    }
}
