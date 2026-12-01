<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\MonthlyAttendanceImport;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
        try {
            foreach ([[$santa, $santaFile, '03'], [$paz, $pazFile, '05'], [$santa, $santaFile, '03']] as [$branch, $path, $day]) {
                $this->post('/admin/attendance', [
                    'period' => '2026-08', 'import_branch' => $branch, 'through' => '2026-08-'.$day,
                    'confirmed' => '1', 'file' => new UploadedFile($path, 'marcaciones.xlsx', test: true),
                ])->assertSessionHasNoErrors();
            }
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
