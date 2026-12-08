<?php

namespace Tests\Feature\Database;

use App\Livewire\MonthlyPayroll;
use App\Models\User;
use App\Services\MonthlyPayrollPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class MonthlyPayrollUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_upload_sets_employee_and_rejects_a_second_month(): void
    {
        Storage::fake('local');
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->administrativeUser();
        $this->actingAs($admin);

        $this->post('/admin/payroll', [
            'period' => '2026-01', 'file' => $this->workbook('SCZ'),
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/payroll');
        $this->post('/admin/payroll', [
            'period' => '2026-02', 'file' => $this->workbook('LPZ'),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseHas('employees', [
            'identity_document' => '00123-1A', 'hire_date' => '2020-02-03', 'seniority_date' => '2020-02-03',
        ]);
        $this->assertDatabaseCount('branches', 1);
        $this->assertDatabaseCount('payroll_items', 1);
        $this->assertDatabaseCount('import_batches', 1);
        $snapshots = DB::table('payroll_items')->orderBy('id')->pluck('snapshot_json')
            ->map(fn (string $value) => json_decode($value, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(['SCZ'], $snapshots->pluck('branch')->all());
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

    public function test_first_flat_workbook_can_create_an_employee_with_a_branch(): void
    {
        Storage::fake('local');
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $this->travelTo(now(MonthlyPayrollPeriod::ZONE)->setDate(2026, 1, 27));
        $admin = $this->administrativeUser();
        $this->actingAs($admin)->post('/admin/payroll', [
            'period' => '2026-01', 'file' => $this->workbook('SCZ', employeeCode: '009'),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', ['employee_code' => '009', 'hire_date' => '2020-02-03']);
        $this->assertDatabaseHas('employee_profiles', [
            'employee_id' => DB::table('employees')->soleValue('id'),
            'branch_id' => DB::table('branches')->where('name', 'SCZ')->soleValue('id'),
        ]);
        $this->assertDatabaseHas('import_rows', ['row_data_json->advance_flag' => 'QUINCENAL']);
        $this->get('/admin/payroll/month/2026-01')->assertOk()->assertSee('QUINCENAL');

        DB::table('import_rows')->update(['row_data_json' => DB::raw("row_data_json - 'advance_flag'")]);
        $payroll = app(MonthlyPayrollPeriod::class);
        $cells = $payroll->preview($company, $payroll->start('2026-01'))['rows'][0]['cells'];
        $this->assertSame('QUINCENAL', $cells['advance_flag']);
        $this->assertSame('0', $cells['advance']);

        $branch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'LPZ', 'name' => 'La Paz']);
        $employee = DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => '017', 'document_type' => 'CI',
            'first_name' => 'Empleado con importe', 'first_surname' => '', 'status' => 'ACTIVE', 'hire_date' => '2020-01-01',
        ]);
        DB::table('employee_profiles')->insert([
            'employee_id' => $employee, 'branch_id' => $branch, 'reported_salary' => '3000', 'full_name' => 'Empleado con importe',
        ]);
        $payroll->saveInputs($company, $payroll->start('2026-01'), $employee, $admin->id, ['advance' => '100']);
        $openingEmployee = DB::table('employees')->where('employee_code', '009')->soleValue('id');
        $openingRow = 'wire:key="payroll-2026-01-'.$openingEmployee.'"';
        $otherRow = 'wire:key="payroll-2026-01-'.$employee.'"';

        Livewire::test(MonthlyPayroll::class, ['month' => '2026-01'])
            ->set('advance', 'quincenal')->assertSeeHtml($openingRow)->assertDontSeeHtml($otherRow)
            ->set('branch', 'la paz')->assertSee('No hay empleados que coincidan con los filtros.')
            ->set('advance', 'importe')->assertSeeHtml($otherRow)->assertDontSeeHtml($openingRow)->assertSee('TOTALES FILTRADOS')
            ->assertSee(route('admin.payroll.month.report', ['month' => '2026-01', 'branch' => 'la paz', 'advance' => 'importe']))
            ->set('advance', '')->set('branch', '')->assertSeeHtml($openingRow)->assertSeeHtml($otherRow);

        $month = $payroll->start('2026-01');
        $payroll->saveCell($company, $month, $openingEmployee, $admin->id, 'salary', '3000');
        $payroll->close($company, $month, $admin->id, $payroll->fingerprint($payroll->preview($company, $month)));
        $filters = ['branch' => 'La Paz', 'advance' => 'importe'];
        $report = $this->get(route('admin.payroll.month.report', ['month' => '2026-01'] + $filters))
            ->assertOk()->assertDownload('planilla-2026-01.xlsx');
        $excelRows = $this->downloadedRows($report->baseResponse->getFile()->getPathname());
        $this->assertSame(['Empleado con importe', 'TOTALES'], array_slice(array_column($excelRows, 8), 1));
        $this->assertEquals(100, $excelRows[2][33]);

        $slips = route('admin.payroll.slips', $payroll->preview($company, $month)['closed_run_id']);
        $pdf = $this->post($slips, ['scope' => 'all'] + $filters)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, preg_match_all('~/Type /Page\\b~', $pdf->getContent()));
        $this->post($slips, ['scope' => 'selected', 'employees' => [$openingEmployee]] + $filters)
            ->assertSessionHasErrors('employees', null, 'payroll_slips');
    }

    public function test_unauthorized_user_cannot_upload_download_or_close(): void
    {
        $this->actingAs(User::factory()->create(['active' => true, 'is_admin' => false]));
        $this->post('/admin/payroll')->assertForbidden();
        $this->get('/admin/payroll/1')->assertForbidden();
        $this->get('/admin/payroll/month/2026-01')->assertForbidden();
        $this->get('/admin/payroll/month/2026-01/report')->assertForbidden();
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
            'file' => 'La empresa ya tiene una carga inicial de planillas.',
        ]);

        $period = DB::table('payroll_periods')->value('id');
        DB::table('payroll_periods')->where('id', $period)->update(['status' => 'CLOSED']);
        $this->post('/admin/payroll', $payload)->assertSessionHasErrors(['file' => 'La empresa ya tiene una carga inicial de planillas.']);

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

    public function test_imports_flat_payroll_by_employee_code_and_downloads_the_identical_workbook(): void
    {
        Storage::fake('local');
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->administrativeUser();
        $employee = DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => '009', 'document_type' => 'CI',
            'identity_document' => 'EMPLOYEE-CI', 'first_name' => 'Ana', 'first_surname' => 'Demo', 'status' => 'ACTIVE',
        ]);
        $file = $this->workbook('SCZ', employeeCode: '009');
        $contents = $file->getContent();

        $this->actingAs($admin)->get('/admin/payroll')->assertOk()->assertSee('Importar Excel');
        $this->post('/admin/payroll', ['period' => '2026-01', 'file' => $file])->assertSessionHasNoErrors();

        $run = DB::table('payroll_runs')->soleValue('id');
        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseHas('import_batches', ['source_sheet' => 'Hoja1', 'total_rows' => 1]);
        $this->assertDatabaseHas('import_rows', ['external_key' => '009', 'employee_id' => $employee]);
        $this->assertDatabaseHas('payroll_items', [
            'run_id' => $run, 'employee_id' => $employee, 'historical_liquido_pagable' => '10.2500',
        ]);
        $this->assertDatabaseHas('import_rows', ['employee_id' => $employee, 'row_data_json->hire_date' => '2020-02-03']);

        $this->get('/admin/payroll')->assertOk()->assertSee('Descargar Excel');
        $download = $this->get("/admin/payroll/{$run}/report")->assertOk()->assertDownload('monthly.xlsx');
        $this->assertSame($contents, $download->streamedContent());

        $this->get('/admin/payroll')->assertSee(route('admin.payroll.show', $run));
        $this->get("/admin/payroll/{$run}")->assertOk()
            ->assertSee('36 columnas')
            ->assertSeeInOrder(['OBS.', '2020-02-03', '10.25', 'Nota <privada>', 'TOTALES'])
            ->assertDontSee('Nota <privada>', false);
        $this->get("/admin/payroll/{$run}?sheet=Hoja1&branch=SCZ")->assertOk()
            ->assertSee('1 fila · 36 columnas')
            ->assertSee('Nota <privada>')
            ->assertDontSee('TOTALES');
        $this->get("/admin/payroll/{$run}?branch=SCZ&advance=quincenal")->assertOk()->assertSee('Nota <privada>');
        $this->get("/admin/payroll/{$run}?branch=SCZ&advance=importe")->assertOk()->assertSee('Nota <privada>');
        $this->get("/admin/payroll/{$run}?sheet=Hoja1&branch=otra")->assertOk()
            ->assertSee('No hay filas para la sucursal elegida.')
            ->assertDontSee('Nota <privada>');
        $this->get("/admin/payroll/{$run}?sheet=Resumen")->assertOk()->assertSee('Datos de otra hoja');
        $this->get("/admin/payroll/{$run}?sheet=Inexistente")->assertNotFound();

        DB::table('payroll_runs')->where('id', $run)->update(['status' => 'CLOSED']);
        DB::table('payroll_periods')->where('month', 1)->update(['status' => 'CLOSED']);
        $this->get('/admin/payroll/month/2026-01')->assertRedirect(route('admin.payroll.show', $run));
        $this->get("/admin/payroll/{$run}?branch=otra")->assertOk()
            ->assertDontSee('Generar boletas PDF')->assertSee('Gestionar reapertura');
        $this->get("/admin/payroll/{$run}?branch=SCZ&advance=quincenal")->assertOk()
            ->assertSee('Generar boletas PDF')->assertSee('name="branch" value="scz"', false);
        $this->get('/admin/payroll/month/2026-01?gestionar=1')->assertOk()->assertSee('Reabrir planilla');
        $filtered = $this->get("/admin/payroll/{$run}/report?sheet=Hoja1&branch=SCZ&advance=quincenal")
            ->assertOk()->assertDownload('planilla-2026-01-filtrada.xlsx');
        $excelRows = $this->downloadedRows($filtered->baseResponse->getFile()->getPathname());
        $this->assertCount(2, $excelRows);
        $this->assertSame('DEMO ANA', $excelRows[1][8]);
        $this->assertSame(7.5, $excelRows[1][32]);
        $slips = route('admin.payroll.slips', $run);
        $this->post($slips, ['scope' => 'all'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post($slips, ['scope' => 'all', 'branch' => 'SCZ', 'advance' => 'quincenal'])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        DB::table('payroll_items')->where('run_id', $run)->update(['historical_snapshot_json' => '{}']);
        DB::table('import_rows')->where('employee_id', $employee)->update(['row_data_json' => '{}']);
        $this->post($slips, ['scope' => 'all'])->assertSessionHasErrors('employees', null, 'payroll_slips');

        $viewer = User::factory()->create();
        $role = DB::table('roles')->insertGetId(['key' => 'payroll-reader', 'name' => 'Consulta de planillas']);
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'payroll.view']);
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $viewer->id]);
        $this->actingAs($viewer)->get('/admin/payroll')->assertOk()->assertDontSee(route('admin.payroll.show', $run));
        $this->get("/admin/payroll/{$run}")->assertForbidden();
        $this->post($slips, ['scope' => 'all'])->assertForbidden();
    }

    /** @return list<array<int, mixed>> */
    private function downloadedRows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        try {
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }

            return $rows;
        } finally {
            $reader->close();
            unlink($path);
        }
    }

    private function workbook(string $branch, ?string $secondCi = null, ?string $employeeCode = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'payroll-test-');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            if ($employeeCode === null) {
                $writer->getCurrentSheet()->setName('PLANILLA TOTAL');
                $writer->addRow(Row::fromValues(['', 'Nº', 'SUCURSAL', 'C.I.', '', '', '', 'APELLIDOS Y NOMBRES', '', '', '', '', '', 'FECHA INGRESO']));
                $writer->addRow(Row::fromValues(['', 1, $branch, '00123-1A', '', '', '', 'PÉREZ DE LA CRUZ ANA', '', '', '', '', '', '03/02/2020']));
            } else {
                $writer->getCurrentSheet()->setName('Hoja1');
                $header = array_replace(array_fill(0, 36, ''), [
                    0 => 'Nº', 1 => 'CODIGO DE EMPLEADO', 2 => 'ANTICIPO', 3 => 'SUCURSAL', 4 => 'C.I.',
                    8 => 'APELLIDOS Y NOMBRES', 14 => 'FECHA INGRESO', 32 => 'ANTICIPO SUELDO', 34 => 'LIQUIDO PAGABLE', 35 => 'OBS.',
                ]);
                $writer->addRow(Row::fromValues($header));
                $row = array_replace(array_fill(0, 36, ''), [
                    0 => 1, 1 => $employeeCode, 2 => 'QUINCENAL', 3 => $branch, 4 => 'PAYROLL-CI', 8 => 'DEMO ANA',
                    14 => 43864, 28 => 17.75, 32 => 7.50, 33 => 7.50, 34 => 10.25, 35 => 'Nota <privada>',
                ]);
                $writer->addRow(Row::fromValues($row));
                $writer->addRow(Row::fromValues(['TOTALES']));
                $writer->addNewSheetAndMakeItCurrent()->setName('Resumen');
                $writer->addRow(Row::fromValues(['Datos de otra hoja']));
            }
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
