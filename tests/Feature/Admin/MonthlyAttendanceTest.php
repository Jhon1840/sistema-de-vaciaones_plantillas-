<?php

namespace Tests\Feature\Admin;

use App\Livewire\MonthlyPayroll;
use App\Models\User;
use App\Services\MonthlyAttendanceImport;
use App\Services\MonthlyPayrollPeriod;
use App\Services\PayrollImportService;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

final class MonthlyAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_import_respects_branches_tolerances_absences_and_duplicate_punches(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 24));
        [$company, $santa, $paz] = $this->calendar();
        $marked = $this->employee($company, $paz, '60');
        $unmarked = $this->employee($company, $paz, '61', '2026-08-06', '2026-08-08');
        $continuous = $this->employee($company, $paz, '62');
        $differentDocument = $this->employee($company, $santa, '63');
        $this->employee($company, $santa, '64', '2026-09-01');
        DB::table('non_working_days')->insert([
            'company_id' => $company, 'branch_id' => $santa, 'calendar_date' => '2026-08-06',
            'label' => 'Feriado local', 'day_type' => 'holiday',
        ]);
        $admin = $this->administrativeUser();
        $leaveType = DB::table('leave_request_types')->insertGetId(['company_id' => $company, 'code' => 'vacation', 'name' => 'Vacaciones']);
        $leave = DB::table('leave_requests')->insertGetId([
            'request_no' => 'TEST-LEAVE', 'employee_id' => $marked, 'request_type_id' => $leaveType,
            'submitted_by_user_id' => $admin->id, 'start_date' => '2026-08-10', 'end_date' => '2026-08-10',
            'requested_days' => 1, 'state' => 'approved',
        ]);
        DB::table('leave_request_days')->insert(['request_id' => $leave, 'work_date' => '2026-08-10', 'portion' => 'full', 'charge_days' => 1]);

        $punches = [
            ['60', 'Sant Cruz', '03/08/2026 08:10 a.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '03/08/2026 12:25 p.m.', 'M/Ent', 'M/Sal'],
            ['60', 'Santa Cruz', '03/08/2026 01:35 p.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '03/08/2026 04:57 p.m.', 'M/Sal'],
            ['60', 'Santa Cruz', '04/08/2026 08:11 a.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '04/08/2026 08:11 a.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '04/08/2026 01:36 p.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '05/08/2026 08:20 a.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '05/08/2026 03:00 p.m.', 'M/Ent', '', 'Invalido'],
            ['60', 'Santa Cruz', '07/08/2026 01:36 p.m.', 'M/Ent'],
            ['60', 'Santa Cruz', '08/08/2026 08:40 a.m.', 'M/Ent', '', 'Invalido'],
            ['60', 'Santa Cruz', '09/08/2026 08:40 a.m.', 'M/Ent'],
            ['62', 'La Paz', new DateTimeImmutable('2026-08-06 08:20'), 'M/Ent'],
            ['62', 'La Paz', '06/08/2026 17:10', 'M/Sal'],
            ['63', 'Santa Cruz', '03/08/2026 08:44', 'M/Ent', '', 'AutoTurno', 'wrong-ci'],
            ['63', 'Santa Cruz', '03/08/2026 12:30', 'M/Sal'],
            ['63', 'Santa Cruz', '03/08/2026 13:30', 'M/Ent'],
            ['63', 'Santa Cruz', '03/08/2026 17:00', 'M/Sal'],
        ];
        $path = $this->workbook($punches);
        try {
            $this->actingAs(User::factory()->create(['active' => true]))->get('/admin/attendance')->assertForbidden();
            $this->actingAs($admin);
            app(MonthlyAttendanceImport::class)->import($path, $company, $admin->id, '2026-08', '2026-08-10');

            $this->assertDatabaseHas('attendance_months', ['source_rows' => 18, 'stored_events' => 17, 'identity_warnings' => 0]);
            $this->assertDay($marked, '2026-08-03', ['status' => 'present', 'branch_id' => $santa, 'late_minutes' => 0, 'early_minutes' => 8]);
            $this->assertDay($marked, '2026-08-04', ['status' => 'review', 'late_minutes' => 17]);
            $this->assertDay($marked, '2026-08-05', ['status' => 'review', 'late_minutes' => 20]);
            $this->assertDay($marked, '2026-08-06', ['status' => 'non_working']);
            $this->assertDay($marked, '2026-08-07', ['status' => 'review', 'late_minutes' => 6]);
            $this->assertDay($marked, '2026-08-08', ['status' => 'review', 'late_minutes' => 0]);
            $this->assertDay($marked, '2026-08-09', ['status' => 'non_working']);
            $this->assertDay($marked, '2026-08-10', ['status' => 'excused']);
            $this->assertDatabaseMissing('attendance_days', ['employee_id' => $marked, 'work_date' => '2026-08-11']);
            $this->assertDay($unmarked, '2026-08-06', ['status' => 'absent', 'branch_id' => $paz]);
            $this->assertDatabaseMissing('attendance_days', ['employee_id' => $unmarked, 'work_date' => '2026-08-05']);
            $this->assertDay($continuous, '2026-08-06', ['status' => 'present', 'late_minutes' => 0, 'early_minutes' => 20]);
            $this->assertDay($differentDocument, '2026-08-03', ['status' => 'present', 'late_minutes' => 44, 'incomplete_punches' => false]);
            $this->assertDatabaseHas('attendance_events', ['employee_id' => $differentDocument, 'occurred_at' => '2026-08-03 08:44:00', 'direction' => 'in']);
            $this->get('/admin/attendance?period=2026-08&employee='.$marked)
                ->assertOk()->assertSee('Días de descuento')->assertSee('Día no laborable')
                ->assertViewHas('rows', function ($rows) use ($marked): bool {
                    $row = collect($rows->items())->firstWhere('id', $marked);

                    return $rows->total() === 4 && $row->late_days === 3 && $row->discount_days === 2
                        && $row->late_minutes === 43 && $row->absent_days === 1;
                });

            app(MonthlyAttendanceImport::class)->import($path, $company, $admin->id, '2026-08', '2026-08-10');
            $this->assertDatabaseCount('attendance_months', 1);
            $this->assertDatabaseCount('attendance_events', 17);
        } finally {
            unlink($path);
        }
    }

    public function test_attendance_edit_requires_permission_records_the_editor_and_survives_reimport(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 24));
        [$company, $branch] = $this->calendar();
        $employee = $this->employee($company, $branch, '1');
        $admin = $this->administrativeUser(['name' => 'Usuario editor']);
        $viewer = User::factory()->create(['active' => true]);
        $role = DB::table('roles')->insertGetId(['key' => 'attendance-viewer', 'name' => 'Consulta de asistencia']);
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $viewer->id]);
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'attendance.view']);
        $path = $this->workbook([['1', 'SCZ', '03/08/2026 08:11', 'M/Ent']]);
        $import = app(MonthlyAttendanceImport::class);
        try {
            $import->import($path, $company, $admin->id, '2026-08', null);
            $id = DB::table('attendance_days')->where('employee_id', $employee)->where('work_date', '2026-08-03')->value('id');
            $url = '/admin/attendance/days/'.$id;
            $changes = ['status' => 'present', 'first_in' => '08:00', 'last_out' => '17:00:00', 'late_minutes' => 0, 'early_minutes' => 0];
            $this->actingAs($viewer)->get($url.'/edit')->assertForbidden();
            $this->put($url, $changes)->assertForbidden();
            $this->actingAs($admin)->get($url.'/edit')->assertOk()->assertSee('Editar asistencia');
            $this->put($url, $changes)->assertSessionHasNoErrors();
            $this->put($url, $changes)->assertSessionHasNoErrors();
            $this->assertDatabaseCount('audit_logs', 1);
            $this->assertDatabaseHas('audit_logs', ['entity_type' => 'attendance_day', 'entity_id' => $id, 'actor_user_id' => $admin->id]);
            $import->import($path, $company, $admin->id, '2026-08', null);
            $this->assertDay($employee, '2026-08-03', ['status' => 'present', 'late_minutes' => 0, 'edited_by' => $admin->id]);
            $this->get('/admin/attendance?period=2026-08&employee='.$employee)->assertOk()->assertSee('Usuario editor');
        } finally {
            unlink($path);
        }
    }

    public function test_bad_replacement_keeps_the_previous_month(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 24));
        [$company, $branch] = $this->calendar();
        $this->employee($company, $branch, '1');
        $admin = $this->administrativeUser();
        $valid = $this->workbook([['1', 'SCZ', '03/08/2026 08:11', 'M/Ent']], includeDocument: false);
        $invalid = $this->workbook([['1', 'SCZ', '03/08/2026 08:10', 'M/Ent'], ['missing', 'SCZ', '03/08/2026 08:10', 'M/Ent']]);
        try {
            app(MonthlyAttendanceImport::class)->import($valid, $company, $admin->id, '2026-08', null);
            $this->actingAs($admin)->post('/admin/attendance', [
                'period' => '2026-08', 'import_branch' => $branch, 'confirmed' => '1', 'file' => new UploadedFile($invalid, 'marcaciones.xlsx', test: true),
            ])->assertSessionHasErrors(['file' => 'Fila 3: el código de empleado missing (ID_codEMP) no está registrado en la empresa.']);
            $this->assertDatabaseCount('attendance_events', 1);
            $this->assertDatabaseHas('attendance_events', ['occurred_at' => '2026-08-03 08:11:00']);
            $this->assertDatabaseCount('attendance_days', 31);
        } finally {
            unlink($valid);
            unlink($invalid);
        }
    }

    public function test_branch_uploads_keep_other_branches_and_their_cutoff(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 24));
        [$company, $santa, $paz] = $this->calendar();
        $first = $this->employee($company, $santa, '1');
        $second = $this->employee($company, $paz, '2');
        $this->actingAs($this->administrativeUser());
        $santaFile = $this->workbook([['1', 'SCZ', '03/08/2026 08:11', 'M/Ent']]);
        $pazFile = $this->workbook([['2', 'La Paz', '05/08/2026 08:10', 'M/Ent']]);
        $conflictFile = $this->workbook([['1', 'La Paz', '03/08/2026 08:20', 'M/Ent']]);
        $period = DB::table('payroll_periods')->insertGetId([
            'company_id' => $company, 'year' => 2026, 'month' => 8,
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'status' => 'OPEN',
        ]);
        try {
            foreach ([[$santa, $santaFile, '03'], [$paz, $pazFile, '05']] as [$branch, $path, $day]) {
                $this->post('/admin/attendance', [
                    'period' => '2026-08', 'import_branch' => $branch, 'through' => '2026-08-'.$day,
                    'confirmed' => '1', 'file' => new UploadedFile($path, 'marcaciones.xlsx', test: true),
                ])->assertSessionHasNoErrors();
            }
            foreach ([$first, $second] as $employee) {
                DB::table('monthly_payroll_inputs')->insert([
                    'period_id' => $period, 'employee_id' => $employee,
                    'inputs' => json_encode(['absence_discount' => '15.25', 'other' => '2.00'], JSON_THROW_ON_ERROR),
                ]);
            }
            $this->post('/admin/attendance', [
                'period' => '2026-08', 'import_branch' => $santa, 'through' => '2026-08-03',
                'confirmed' => '1', 'file' => new UploadedFile($santaFile, 'marcaciones.xlsx', test: true),
            ])->assertSessionHasNoErrors();
            $this->post('/admin/attendance', [
                'period' => '2026-08', 'import_branch' => $paz, 'confirmed' => '1',
                'file' => new UploadedFile($santaFile, 'marcaciones.xlsx', test: true),
            ])->assertSessionHasErrors(['file' => 'Fila 2: la marcación corresponde a otra sucursal.']);
            $this->post('/admin/attendance', [
                'period' => '2026-08', 'import_branch' => $paz, 'confirmed' => '1',
                'file' => new UploadedFile($conflictFile, 'marcaciones.xlsx', test: true),
            ])->assertSessionHasErrors([
                'file' => 'Un empleado con marcas el 2026-08-03 ya tiene una jornada registrada en otra carga de asistencia.',
            ]);

            $this->assertDatabaseCount('attendance_months', 2);
            $this->assertDatabaseHas('monthly_payroll_inputs', ['employee_id' => $first, 'inputs->absence_discount' => null, 'inputs->other' => '2.00']);
            $this->assertDatabaseHas('monthly_payroll_inputs', ['employee_id' => $second, 'inputs->absence_discount' => '15.25', 'inputs->other' => '2.00']);
            $this->assertDatabaseCount('attendance_events', 2);
            $this->assertDatabaseHas('attendance_events', ['employee_id' => $first, 'branch_id' => $santa, 'occurred_at' => '2026-08-03 08:11:00']);
            $this->assertDatabaseHas('attendance_events', ['employee_id' => $second, 'branch_id' => $paz, 'occurred_at' => '2026-08-05 08:10:00']);
            $this->assertDatabaseHas('attendance_months', ['branch_id' => $paz, 'through_date' => '2026-08-05']);
            $this->assertDatabaseMissing('attendance_days', ['employee_id' => $first, 'work_date' => '2026-08-05']);
            $this->assertDay($second, '2026-08-05', ['branch_id' => $paz, 'status' => 'review']);
            $this->get('/admin/attendance?period=2026-08')->assertOk();
        } finally {
            unlink($santaFile);
            unlink($pazFile);
            unlink($conflictFile);
        }
    }

    public function test_absence_discount_uses_the_latest_successful_action_for_the_employee_and_month(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 5)->setTime(16, 0));
        Storage::fake('local');
        [$company, $santa, $paz] = $this->calendar();
        $employee = $this->employee($company, $santa, '1');
        $otherEmployee = $this->employee($company, $paz, '2');
        DB::table('employee_profiles')->where('employee_id', $employee)->update(['reported_salary' => '4000.25']);
        DB::table('non_working_days')->insert([
            'company_id' => $company, 'branch_id' => $santa, 'calendar_date' => '2026-11-02',
            'label' => 'Feriado local', 'day_type' => 'holiday', 'affects_attendance' => true,
        ]);
        $admin = $this->administrativeUser();
        $this->actingAs($admin);
        $source = app(PayrollImportService::class)->registerSource($company, $admin->id, 'apertura.xlsx', 'xlsx', 'apertura');
        DB::table('import_batches')->where('id', $source)->update(['status' => 'COMMITTED']);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $previousMonth = $payroll->start('2026-10');
        $payroll->saveInputs($company, $month, $employee, $admin->id, [
            'production_bonus' => '599.75', 'rc_iva' => '15', 'advance' => '40',
        ]);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'other', '20.00');
        $payroll->saveCell($company, $previousMonth, $employee, $admin->id, 'absence_discount', '32.50');
        $payroll->saveCell($company, $month, $otherEmployee, $admin->id, 'absence_discount', '18.50');

        $firstPunch = ['1', 'SCZ', '04/11/2026 08:00', 'M/Ent'];
        $original = $this->workbook([$firstPunch]);
        $replacement = $this->workbook([
            ['1', 'SCZ', '03/11/2026 08:00', 'M/Ent'],
            ['1', 'SCZ', '03/11/2026 12:30', 'M/Sal'],
            ['1', 'SCZ', '03/11/2026 13:30', 'M/Ent'],
            ['1', 'SCZ', '03/11/2026 17:00', 'M/Sal'],
            $firstPunch,
        ]);
        $invalid = $this->workbook([$firstPunch, ['missing', 'SCZ', '04/11/2026 09:00', 'M/Ent']]);
        $otherBranch = $this->workbook([['2', 'LAPAZ', '04/11/2026 08:00', 'M/Ent']]);
        $upload = fn (int $branch, string $path) => $this->post('/admin/attendance', [
            'period' => '2026-11', 'import_branch' => $branch, 'through' => '2026-11-04',
            'confirmed' => '1', 'file' => new UploadedFile($path, 'marcaciones.xlsx', test: true),
        ]);
        $readRow = fn (int $id, $period): array => collect($payroll->preview($company, $period)['rows'])->firstWhere('employee_id', $id);

        try {
            $upload($santa, $original)->assertSessionHasNoErrors();
            $row = $readRow($employee, $month);
            $this->assertSame(1, $row['absence_days']);
            $this->assertSame(1, $row['attendance_review']);
            $this->assertSame('133.34', $row['cells']['absence_discount']);
            $this->assertSame('4600.00', $row['cells']['gross']);
            $this->assertSame('793.00', $row['cells']['deductions']);
            $this->assertSame('3807.00', $row['cells']['net']);
            $this->assertDay($employee, '2026-11-01', ['status' => 'non_working']);
            $this->assertDay($employee, '2026-11-02', ['status' => 'non_working']);

            $component = Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])->assertSee('DESCUENTO POR FALTAS');
            $cell = ['employee' => $employee, 'field' => 'absence_discount'];
            $component->call('mountAction', 'editCell', $cell)
                ->set('mountedActions.0.data.value', '-1')->call('callMountedAction')->assertHasErrors();
            $this->assertSame('133.34', $readRow($employee, $month)['cells']['absence_discount']);
            $component->set('mountedActions.0.data.value', '75.25')->call('callMountedAction')->assertHasNoErrors();
            $this->assertSame('75.25', $readRow($employee, $month)['cells']['absence_discount']);
            $component->call('mountAction', 'editCell', $cell)
                ->set('mountedActions.0.data.value', null)->call('callMountedAction')->assertHasNoErrors();
            $this->assertSame('133.34', $readRow($employee, $month)['cells']['absence_discount']);
            $component->call('mountAction', 'editCell', $cell)
                ->set('mountedActions.0.data.value', '0')->call('callMountedAction')->assertHasNoErrors();
            $this->assertSame('0.00', $readRow($employee, $month)['cells']['absence_discount']);

            $upload($paz, $otherBranch)->assertSessionHasNoErrors();
            $upload($santa, $invalid)->assertSessionHasErrors('file');
            $row = $readRow($employee, $month);
            $this->assertSame('0', $row['inputs']['absence_discount']);
            $this->assertSame(1, $row['absence_days']);
            $this->assertSame('3940.34', $row['cells']['net']);
            $component->call('mountAction', 'editCell', $cell)
                ->set('mountedActions.0.data.value', '75.25')->call('callMountedAction')->assertHasNoErrors();
            $payroll->saveCell($company, $month, $otherEmployee, $admin->id, 'absence_discount', '18.50');

            $upload($santa, $replacement)->assertSessionHasNoErrors();
            $row = $readRow($employee, $month);
            $this->assertArrayNotHasKey('absence_discount', $row['inputs']);
            $this->assertSame(0, $row['absence_days']);
            $this->assertSame(1, $row['attendance_review']);
            $this->assertSame('0.00', $row['cells']['absence_discount']);
            $this->assertSame('20.00', $row['cells']['other']);
            $this->assertSame('659.66', $row['cells']['deductions']);
            $this->assertSame('3940.34', $row['cells']['net']);
            $this->assertSame('18.50', $readRow($otherEmployee, $month)['cells']['absence_discount']);
            $this->assertSame('32.50', $readRow($employee, $previousMonth)['cells']['absence_discount']);
        } finally {
            foreach ([$original, $replacement, $invalid, $otherBranch] as $path) {
                unlink($path);
            }
        }
    }

    public function test_imports_month_first_punches_when_coverage_is_confirmed(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 12, 1));
        [$company] = $this->calendar();
        $branch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'SUCRE', 'name' => 'Sucre']);
        $employees = [];
        for ($code = 1; $code <= 7; $code++) {
            $employees[] = $this->employee($company, $branch, (string) $code);
        }
        $punches = array_map(fn (int $index): array => [
            (string) ($index % 7 + 1), 'Sucre', $index < 21 ? '11/18/2026 14:27:15' : '11/19/2026 08:02:26', 'Entrada',
        ], range(0, 39));
        $file = $this->workbook($punches);
        try {
            $payload = ['period' => '2026-11', 'import_branch' => $branch];
            $this->actingAs($this->administrativeUser())->get('/admin/attendance')
                ->assertOk()->assertSee('Importar Excel')->assertDontSee('Previsualizar Excel');
            $this->post('/admin/attendance', $payload + ['file' => new UploadedFile($file, 'sucre.xlsx', test: true)])
                ->assertSessionHasErrors('confirmed');
            $this->assertDatabaseCount('attendance_events', 0);
            $this->post('/admin/attendance', $payload + ['confirmed' => '1', 'file' => new UploadedFile($file, 'sucre.xlsx', test: true)])
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('attendance_months', ['branch_id' => $branch, 'source_rows' => 40]);
            $this->assertDatabaseHas('attendance_events', [
                'employee_id' => $employees[0], 'branch_id' => $branch, 'occurred_at' => '2026-11-18 14:27:15', 'direction' => 'review',
            ]);
            $this->assertDay($employees[0], '2026-11-18', ['status' => 'review']);
        } finally {
            unlink($file);
        }
    }

    public function test_import_detects_text_dates_using_the_month_and_rejects_unresolved_dates(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 12, 20));
        [$company, $branch] = $this->calendar();
        $employee = $this->employee($company, $branch, '1');
        $this->actingAs($this->administrativeUser());
        $file = $this->workbook([
            ['1', 'Sant Cruz', '11/12/2026 07:38', 'M/Ent'],
            ['1', 'Santa Cruz', new DateTimeImmutable('2026-11-12 12:06:00'), 'M/Ent', 'M/Sal'],
            ['1', 'SCZ', '18/11/2026 08:00', 'M/Ent'],
        ]);
        $invalid = $this->workbook([['1', 'SCZ', '11/31/2026 08:00', 'M/Ent']]);
        try {
            $payload = ['period' => '2026-11', 'import_branch' => $branch, 'confirmed' => '1'];
            $this->post('/admin/attendance', $payload + ['file' => new UploadedFile($file, 'marcaciones.xlsx', test: true)])
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('attendance_events', ['employee_id' => $employee, 'occurred_at' => '2026-11-12 07:38:00', 'direction' => 'in']);
            $this->assertDatabaseHas('attendance_events', ['employee_id' => $employee, 'occurred_at' => '2026-11-12 12:06:00', 'direction' => 'out']);
            $this->assertDatabaseHas('attendance_events', ['employee_id' => $employee, 'occurred_at' => '2026-11-18 08:00:00']);
            $this->post('/admin/attendance', ['period' => '2026-10'] + $payload + ['file' => new UploadedFile($file, 'marcaciones.xlsx', test: true)])
                ->assertSessionHasErrors(['file' => 'Fila 2: la fecha y hora son ambiguas para el mes seleccionado. Use una fecha de Excel o el formato AAAA-MM-DD con la hora.']);
            $this->post('/admin/attendance', $payload + ['file' => new UploadedFile($invalid, 'marcaciones.xlsx', test: true)])
                ->assertSessionHasErrors(['file' => 'Fila 2: se necesita ID_codEMP, sucursal y una fecha y hora válidas.']);
            $this->assertDatabaseCount('attendance_events', 3);
        } finally {
            unlink($file);
            unlink($invalid);
        }
    }

    public function test_imports_one_hundred_thousand_unique_punches_and_paginates_the_report(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 24));
        [$company, $branch] = $this->calendar();
        $admin = $this->administrativeUser();
        foreach (array_chunk(range(1, 1250), 250) as $ids) {
            DB::table('employees')->insert(array_map(fn (int $id) => $this->employeeFields($company, (string) $id), $ids));
        }
        $weekdays = collect(range(1, 31))->filter(fn (int $day) => (int) (new DateTimeImmutable("2026-08-$day"))->format('N') <= 5)->take(20);
        $punches = function () use ($weekdays): iterable {
            foreach (range(1, 1250) as $id) {
                foreach ($weekdays as $day) {
                    $date = sprintf('%02d/08/2026', $day);
                    foreach (['08:11' => 'M/Ent', '12:30' => 'M/Sal', '13:36' => 'M/Ent', '17:00' => 'M/Sal'] as $time => $direction) {
                        yield [(string) $id, 'SCZ', "$date $time", $direction];
                    }
                }
            }
        };
        $path = $this->workbook($punches());
        try {
            $start = microtime(true);
            app(MonthlyAttendanceImport::class)->import($path, $company, $admin->id, '2026-08', null);
            fwrite(STDOUT, sprintf("\nAttendance load: 100,000 unique punches in %.2fs, PHP peak %.1f MiB.\n", microtime(true) - $start, memory_get_peak_usage(true) / 1048576));
            $this->assertDatabaseCount('attendance_events', 100000);
            $this->assertDatabaseCount('attendance_days', 38750);
            $this->actingAs($admin)->get('/admin/attendance?period=2026-08&branch='.$branch.'&page=2')
                ->assertOk()->assertViewHas('rows', function ($rows): bool {
                    $row = $rows->items()[0];

                    return $rows->total() === 1250 && $rows->count() === 25
                        && $row->late_days === 20 && $row->discount_days === 12 && $row->late_minutes === 340 && $row->absent_days === 6;
                });
        } finally {
            unlink($path);
        }
    }

    private function assertDay(int $employee, string $date, array $values): void
    {
        $this->assertDatabaseHas('attendance_days', ['employee_id' => $employee, 'work_date' => $date, ...$values]);
    }

    /** @return array{int, int, int} */
    private function calendar(): array
    {
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);
        $branches = [];
        foreach (['SCZ' => 'Santa Cruz', 'LAPAZ' => 'La Paz'] as $code => $name) {
            $schedule = DB::table('work_schedules')->insertGetId(['company_id' => $company, 'code' => $code, 'name' => $name]);
            $branches[] = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => $code, 'name' => $name, 'work_schedule_id' => $schedule]);
            foreach (range(1, 6) as $day) {
                DB::table('work_schedule_days')->insert([
                    'schedule_id' => $schedule, 'iso_weekday' => $day, 'is_working' => true,
                    'morning_start' => '08:00', 'morning_end' => $code === 'LAPAZ' ? '17:30' : '12:30',
                    'afternoon_start' => $code === 'SCZ' ? '13:30' : null, 'afternoon_end' => $code === 'SCZ' ? '17:00' : null,
                    'morning_tolerance_minutes' => $code === 'SCZ' ? 10 : 20, 'afternoon_tolerance_minutes' => $code === 'SCZ' ? 5 : null,
                ]);
            }
        }

        return [$company, ...$branches];
    }

    private function employee(int $company, int $branch, string $code, string $hired = '2026-08-01', ?string $terminated = null): int
    {
        $id = DB::table('employees')->insertGetId([...$this->employeeFields($company, $code), 'hire_date' => $hired, 'termination_date' => $terminated]);
        DB::table('employee_profiles')->insert(['employee_id' => $id, 'full_name' => "Empleado $code", 'branch_id' => $branch]);

        return $id;
    }

    private function employeeFields(int $company, string $code): array
    {
        return [
            'company_id' => $company, 'employee_code' => $code, 'document_type' => 'CI', 'identity_document' => 'doc-'.$code,
            'first_name' => 'Empleado', 'first_surname' => $code, 'status' => 'ACTIVE', 'hire_date' => '2026-08-01', 'seniority_date' => '2026-08-01',
        ];
    }

    private function workbook(iterable $punches, bool $includeDocument = true): string
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance-');
        $writer = new Writer;
        $writer->openToFile($path);
        $headers = ['ID_codEMP', 'AC-No.', 'Sucursal', 'CI', 'Nombre del Empleado', 'Marcaciones', 'NvoEstado', 'Tipo', 'Cambio', 'Dpto.'];
        $writer->addRow(Row::fromValues($includeDocument ? $headers : array_values(array_diff($headers, ['CI']))));
        foreach ($punches as $punch) {
            [$id, $branch, $at, $state] = $punch;
            $row = [$id, '', $branch, $punch[6] ?? '', '', $at, $state, $punch[4] ?? '', $punch[5] ?? 'AutoTurno', ''];
            if (! $includeDocument) {
                array_splice($row, 3, 1);
            }
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $path;
    }
}
