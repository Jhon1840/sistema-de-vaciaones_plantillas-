<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class MonthlyPayrollUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_upload_reuses_ci_and_preserves_branch_and_entry_date(): void
    {
        Storage::fake('local');
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->administrativeUser();
        $this->actingAs($admin);

        foreach ([1 => 'SCZ', 2 => 'LPZ'] as $month => $branch) {
            $file = $this->workbook($branch);
            $this->post('/admin/payroll', [
                'period' => "2026-0{$month}", 'file' => $file,
            ])->assertSessionHasNoErrors()->assertRedirect('/admin/payroll');
        }

        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseHas('employees', [
            'identity_document' => '00123-1A', 'hire_date' => '2020-02-03', 'seniority_date' => '2020-02-03',
        ]);
        $this->assertDatabaseCount('branches', 2);
        $this->assertDatabaseCount('payroll_items', 2);
        $this->assertDatabaseCount('import_batches', 2);
        $snapshots = DB::table('payroll_items')->orderBy('id')->pluck('snapshot_json')
            ->map(fn (string $value) => json_decode($value, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(['SCZ', 'LPZ'], $snapshots->pluck('branch')->all());
        $this->assertSame('PÉREZ DE LA CRUZ ANA', $snapshots[0]['full_name']);
        foreach (DB::table('import_batches')->pluck('storage_path') as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_upload_uses_the_configured_company_instead_of_a_submitted_company_id(): void
    {
        Storage::fake('local');
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        $otherCompany = DB::table('companies')->insertGetId(['code' => 'OTHER', 'legal_name' => 'Other company']);
        config(['workforce.company_code' => 'LATCO']);
        $this->actingAs($this->administrativeUser());

        $this->post('/admin/payroll', [
            'company_id' => $otherCompany, 'period' => '2026-01', 'file' => $this->workbook('SCZ'),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payroll_periods', ['company_id' => $company, 'year' => 2026, 'month' => 1]);
        $this->assertDatabaseMissing('payroll_periods', ['company_id' => $otherCompany]);
    }

    public function test_unauthorized_user_cannot_upload_download_or_close(): void
    {
        $this->actingAs(User::factory()->create(['active' => true, 'is_admin' => false]));
        $this->post('/admin/payroll')->assertForbidden();
        $this->post('/admin/payroll/1/close')->assertForbidden();
        $this->get('/admin/payroll/1/report')->assertForbidden();
        $this->assertDatabaseCount('import_batches', 0);
    }

    public function test_duplicate_upload_and_upload_after_closing_do_not_modify_committed_data(): void
    {
        Storage::fake('local');
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $this->actingAs($this->administrativeUser());
        $file = $this->workbook('SCZ');
        $payload = ['period' => '2026-01', 'file' => $file];

        $this->post('/admin/payroll', $payload)->assertSessionHasNoErrors();
        $items = DB::table('payroll_items')->orderBy('id')->get()->toJson();
        $paths = Storage::disk('local')->allFiles();
        $this->post('/admin/payroll', $payload)->assertSessionHasErrors([
            'file' => 'Este archivo ya fue importado en el período seleccionado.',
        ]);

        $period = DB::table('payroll_periods')->value('id');
        DB::table('payroll_periods')->where('id', $period)->update(['status' => 'CLOSED']);
        $this->post('/admin/payroll', $payload)->assertSessionHasErrors(['file' => 'El período ya está cerrado.']);

        $this->assertSame($items, DB::table('payroll_items')->orderBy('id')->get()->toJson());
        $this->assertSame($paths, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseCount('import_batches', 1);
    }

    public function test_failed_second_row_rolls_back_employee_branch_and_private_file(): void
    {
        Storage::fake('local');
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $this->actingAs($this->administrativeUser());
        $this->post('/admin/payroll', [
            'period' => '2026-01', 'file' => $this->workbook('SCZ', str_repeat('9', 61)),
        ])->assertSessionHasErrors(['file' => 'Fila 3: el C.I. o la sucursal supera la longitud permitida.']);

        foreach (['employees', 'branches', 'payroll_periods', 'import_batches', 'import_rows', 'payroll_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function workbook(string $branch, ?string $secondCi = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'payroll-test-');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('PLANILLA TOTAL');
            $writer->addRow(Row::fromValues(['', 'Nº', 'SUCURSAL', 'C.I.', '', '', '', 'APELLIDOS Y NOMBRES', '', '', '', '', '', 'FECHA INGRESO']));
            $writer->addRow(Row::fromValues(['', 1, $branch, '00123-1A', '', '', '', 'PÉREZ DE LA CRUZ ANA', '', '', '', '', '', '03/02/2020']));
            if ($secondCi !== null) {
                $writer->addRow(Row::fromValues(['', 2, $branch, $secondCi, '', '', '', 'OTRO EMPLEADO', '', '', '', '', '', '03/02/2020']));
            }
            $writer->close();

            return UploadedFile::fake()->createWithContent('monthly.xlsx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
