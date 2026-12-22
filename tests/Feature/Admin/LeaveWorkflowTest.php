<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\LeaveModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class LeaveWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_an_approved_request_records_the_editor_and_replaces_the_vacation_charge(): void
    {
        [, $approver, $payload] = $this->fixture();
        $this->actingAs($approver)->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        $record = DB::table('leave_requests')->sole();
        $editor = User::factory()->create();
        DB::table('role_user')->insert([
            'user_id' => $editor->id,
            'role_id' => DB::table('roles')->where('key', 'talent-human')->value('id'),
        ]);
        $detail = route('admin.leave.show', $record->id);
        $edit = route('admin.leave.edit', $record->id);
        $update = route('admin.leave.update', $record->id);
        $this->actingAs(User::factory()->create())->put($update, $payload)->assertForbidden();
        $this->actingAs($editor)->get($edit)->assertOk()->assertSee('Guardar cambios');
        $this->travelTo(now('America/La_Paz')->setDate(2026, 12, 2)->setTime(15, 30));
        $changed = [...$payload, 'half_days' => [], 'applicant_comment' => 'Fechas confirmadas'];
        $this->put($update, $changed)->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_requests', [
            'id' => $record->id, 'requested_days' => '2.00', 'state' => 'approved',
            'approver_user_id' => $approver->id, 'applicant_comment' => 'Fechas confirmadas',
        ]);
        $this->assertSame(-2.0, (float) DB::table('vacation_ledger')->where('request_id', $record->id)->sum('delta_days'));
        $this->get($detail)->assertOk()->assertSee($editor->name)->assertSee('2026-12-02 15:30:00');
        $this->put($update, $changed)->assertRedirect($detail);
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'leave_request')->where('action', 'edited')->count());
        $this->actingAs($approver)->post(route('admin.leave.cancel', $record->id))->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) DB::table('vacation_ledger')->where('request_id', $record->id)->sum('delta_days'));
        $this->get($edit)->assertNotFound();
    }

    public function test_custom_role_with_permissions_can_register_and_cancel_an_approved_vacation(): void
    {
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 24));
        [$actor, $approver, $payload] = $this->fixture();
        DB::table('vacation_ledger')->insert([
            'employee_id' => $payload['employee_id'], 'entry_date' => '2026-01-01', 'recorded_at' => now(),
            'entry_type' => 'adjustment', 'delta_days' => '0.50', 'source_key' => 'test-opening',
        ]);
        $viewer = User::factory()->create(['active' => true]);
        $role = DB::table('roles')->insertGetId(['key' => 'leave-viewer', 'name' => 'Consulta de licencias']);
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'leave.view']);
        DB::table('role_user')->insert(['user_id' => $viewer->id, 'role_id' => $role]);
        $this->actingAs($viewer)->get('/admin/leave')->assertOk()->assertDontSee('Nueva solicitud');
        $this->get('/admin/leave/create')->assertForbidden();
        $this->actingAs($approver)->get('/admin/leave')->assertOk()->assertSee('Nueva solicitud');
        $this->actingAs($viewer);
        $this->post('/admin/leave', $payload)->assertForbidden();
        $this->actingAs($approver)->get('/admin/leave/create')->assertOk()
            ->assertSee('Autorizador')->assertSee($approver->name)->assertSee('Registrar y aprobar');
        $this->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        $request = DB::table('leave_requests')->sole();
        $this->assertSame('approved', $request->state);
        $this->assertSame($approver->id, $request->approver_user_id);
        $this->assertSame($approver->id, $request->submitted_by_user_id);
        $this->assertSame($request->submitted_at, $request->decided_at);
        $this->assertNotEmpty($request->request_no);
        $this->assertSame('1.50', $request->requested_days);
        $slipUrl = route('admin.leave.vacation-slip', $request->id);
        $this->get('/admin/leave?q='.$request->request_no)
            ->assertOk()->assertViewIs('admin.leave.index')
            ->assertSee($request->request_no)
            ->assertSeeText('SOL-…'.substr($request->request_no, -6))
            ->assertDontSeeText($request->request_no)
            ->assertSee($slipUrl)
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1);
        $this->assertDatabaseHas('vacation_ledger', ['request_id' => $request->id, 'delta_days' => '-1.50']);
        $this->get('/admin/leave')->assertOk()->assertSeeText('Imprimir')->assertSee('Imprimir boleta')->assertSee($slipUrl);
        $detail = route('admin.leave.show', $request->id);
        $cancel = route('admin.leave.cancel', $request->id);
        $this->get($detail)->assertOk()->assertSee($slipUrl)->assertSee($cancel)->assertDontSee('Resolver solicitud');
        $slip = $this->get($slipUrl)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=boleta-vacacion-'.$request->id.'.pdf');
        $this->assertStringStartsWith('%PDF-', $slip->getContent());
        $this->post(route('admin.leave.decide', $request->id), ['state' => 'approved'])->assertSessionHasErrors('state');
        $this->assertSame(1, DB::table('vacation_ledger')->where('request_id', $request->id)->count());
        $this->get('/admin/leave/vacation-history?'.http_build_query([
            'employee' => $payload['employee_id'],
            'branch' => $request->branch_id,
        ]))->assertOk()->assertSee($request->request_no)->assertSee('-1,00')
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1)
            ->assertViewHas('movements', fn ($movements) => $movements->total() === 2);
        $this->get('/admin/leave/vacation-history?to=2026-01-01')->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 0)
            ->assertViewHas('movements', fn ($movements) => $movements->total() === 1);
        $this->get('/admin/payroll')->assertForbidden();
        $this->get('/admin/employees/create')->assertForbidden();

        $otherTalent = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $otherTalent->id, 'role_id' => DB::table('roles')->where('key', 'talent-human')->value('id')]);
        $this->actingAs($otherTalent)->get($detail)->assertDontSee($cancel);
        $this->post($cancel)->assertForbidden();
        $this->actingAs($actor)->post($cancel)->assertForbidden();
        $this->actingAs($approver)->post($cancel)->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_requests', ['id' => $request->id, 'state' => 'cancelled', 'decided_at' => $request->decided_at]);
        $charge = DB::table('vacation_ledger')->where('source_key', 'leave-approval:'.$request->id)->sole();
        $this->assertDatabaseHas('vacation_ledger', [
            'request_id' => $request->id, 'delta_days' => '1.50', 'entry_type' => 'leave_cancelled',
            'reversed_entry_id' => $charge->id, 'actor_user_id' => $approver->id,
        ]);
        $this->post($cancel)->assertSessionHasErrors('state');
        $this->assertSame(2, DB::table('vacation_ledger')->where('request_id', $request->id)->count());
        $this->get($slipUrl)->assertNotFound();
        $this->get($detail)->assertSee('Cancelada')->assertDontSee($cancel);
        $this->get('/admin/leave?state=cancelled')->assertOk()->assertSee($request->request_no);
        $this->get('/admin/leave/vacation-history?employee='.$payload['employee_id'])
            ->assertOk()->assertSee('Devolución por cancelación')->assertSee('0,50')
            ->assertViewHas('balance', fn ($balance) => (float) $balance === 0.5);

        $this->actingAs(User::factory()->create())->get($slipUrl)->assertForbidden();
        DB::table('companies')->insert(['code' => 'OTHER', 'legal_name' => 'Otra empresa']);
        config(['workforce.company_code' => 'OTHER']);
        $this->actingAs($actor)->get($slipUrl)->assertNotFound();
    }

    public function test_registering_and_cancelling_non_vacation_requests_does_not_affect_balance(): void
    {
        [, $approver, $payload] = $this->fixture();
        foreach (['permission', 'absence', 'compensation', 'day-off'] as $code) {
            $type = DB::table('leave_request_types')->where('code', $code)->value('id');
            $reason = DB::table('leave_reasons')->where('request_type_id', $type)->first()->id;
            $this->actingAs($approver)->post('/admin/leave', [...$payload, 'request_type_id' => $type, 'reason_id' => $reason])->assertSessionHasNoErrors();
            $id = DB::table('leave_requests')->max('id');
            $this->assertDatabaseHas('leave_requests', ['id' => $id, 'state' => 'approved']);
            $this->get(route('admin.leave.vacation-slip', $id))->assertNotFound();
            $this->get(route('admin.leave.show', $id))->assertDontSee('Imprimir boleta');
            $this->post(route('admin.leave.cancel', $id))->assertSessionHasNoErrors();
            $this->assertDatabaseHas('leave_requests', ['id' => $id, 'state' => 'cancelled']);
        }
        $this->assertDatabaseCount('vacation_ledger', 0);
        $this->assertSame(4, DB::table('leave_requests')->distinct()->count('request_no'));
    }

    public function test_employee_lookup_preview_and_server_owned_fields(): void
    {
        [$actor, $approver, $payload] = $this->fixture();
        $this->actingAs($approver)->getJson('/admin/leave/employees?q=VAC001')->assertOk()
            ->assertExactJson([['id' => $payload['employee_id'], 'name' => 'Ana Paz', 'code' => 'VAC001', 'position' => null, 'area' => null, 'branch' => 'Santa Cruz']]);
        $query = http_build_query(array_intersect_key($payload, array_flip(['employee_id', 'start_date', 'end_date', 'half_days'])));
        $this->getJson('/admin/leave/preview?'.$query)->assertOk()->assertJsonPath('total', '1.50')->assertJsonPath('missing_years.0', 2026);
        $this->post('/admin/leave', [...$payload, 'request_no' => 'FORGED', 'submitted_at' => '2025-01-01', 'state' => 'approved'])->assertSessionHasErrors(['request_no', 'submitted_at', 'state']);
        $this->post('/admin/leave', [...$payload, 'approver_user_id' => $actor->id])->assertSessionHasErrors('approver_user_id');
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_legacy_pending_request_can_be_resolved_by_its_assigned_approver(): void
    {
        [$actor, $approver, $payload] = $this->fixture();
        $this->actingAs($approver)->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        DB::table('leave_requests')->update(['state' => 'requested', 'decided_at' => null, 'submitted_by_user_id' => $actor->id]);
        DB::table('vacation_ledger')->delete();
        $record = DB::table('leave_requests')->sole();
        $before = (array) $record;
        $url = route('admin.leave.decide', $record->id);
        DB::table('users')->where('id', $approver->id)->update(['active' => false]);
        $this->actingAs($approver->fresh())->post($url, ['state' => 'approved'])->assertForbidden();
        $this->assertSame($before, (array) DB::table('leave_requests')->sole());
        $this->assertDatabaseCount('vacation_ledger', 0);
        DB::table('users')->where('id', $approver->id)->update(['active' => true]);
        $this->actingAs($approver->fresh())->post($url, ['state' => 'approved'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('vacation_ledger', ['request_id' => $record->id, 'delta_days' => '-1.50']);
        $this->post(route('admin.leave.cancel', $record->id))->assertSessionHasNoErrors();
        $this->assertEquals(0.0, DB::table('vacation_ledger')->sum('delta_days'));
    }

    public function test_catalog_count_seed_password_preservation_and_multiple_vacation_charges(): void
    {
        [, $approver, $payload] = $this->fixture();
        $this->assertSame(5, DB::table('leave_request_types')->count());
        $this->assertSame(22, DB::table('leave_reasons')->count());
        $seedUser = User::factory()->create(['active' => true]);
        $hash = $seedUser->password;
        config(['workforce.talent_email' => $seedUser->email, 'workforce.talent_password' => 'Changed-password-987']);
        $this->seed(LeaveModuleSeeder::class);
        $this->assertSame($hash, $seedUser->fresh()->password);
        $this->assertSame(['employees.view', 'leave.create', 'leave.decide', 'leave.view'], DB::table('role_permissions')->where('role_id', DB::table('roles')->where('key', 'talent-human')->value('id'))->orderBy('permission')->pluck('permission')->all());
        DB::table('vacation_ledger')->insert(['employee_id' => $payload['employee_id'], 'entry_date' => '2026-01-01', 'recorded_at' => now(), 'entry_type' => 'adjustment', 'delta_days' => '2.00', 'source_key' => 'own-opening']);
        $this->actingAs($approver)->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        $this->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        $b = DB::table('leave_requests')->max('id');
        $this->assertEquals(-1.0, DB::table('vacation_ledger')->sum('delta_days'));
        $this->assertDatabaseHas('leave_requests', ['id' => $b, 'state' => 'approved']);
    }

    public function test_other_branch_holiday_and_later_calendar_edits_do_not_change_request(): void
    {
        [, $approver, $payload] = $this->fixture();
        $db = DB::class;
        $company = $db::table('companies')->value('id');
        $branch = $db::table('branches')->insertGetId(['company_id' => $company, 'code' => 'CBBA', 'name' => 'Cochabamba']);
        $db::table('non_working_days')->insert(['company_id' => $company, 'branch_id' => $branch, 'calendar_date' => '2026-11-27', 'label' => 'Other branch', 'day_type' => 'holiday', 'affects_vacation' => true]);
        $this->actingAs($approver)->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        $r = $db::table('leave_requests')->sole();
        $this->assertSame('1.50', $r->requested_days);
        $snapshot = $r->calendar_summary;
        $ownBranch = $db::table('employee_profiles')->where('employee_id', $payload['employee_id'])->value('branch_id');
        $db::table('non_working_days')->insert(['company_id' => $company, 'branch_id' => $ownBranch, 'calendar_date' => '2026-11-27', 'label' => 'Later holiday', 'day_type' => 'holiday', 'affects_vacation' => true]);
        $this->assertSame($snapshot, $db::table('leave_requests')->sole()->calendar_summary);
        $this->assertSame('1.50', $db::table('leave_requests')->sole()->requested_days);
    }

    public function test_calendar_shows_approved_ranges_with_company_filters(): void
    {
        [, $approver, $payload] = $this->fixture();
        $calendar = route('admin.leave.calendar');
        $this->actingAs($approver)->get('/admin/leave')->assertSee($calendar);
        $this->post('/admin/leave', [...$payload, 'start_date' => '2026-11-30', 'end_date' => '2026-12-02', 'half_days' => []])
            ->assertSessionHasNoErrors();
        $vacation = DB::table('leave_requests')->sole();
        DB::table('leave_requests')->where('id', $vacation->id)->update(['area_name' => 'Operaciones']);
        $this->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        $this->post(route('admin.leave.cancel', DB::table('leave_requests')->max('id')))->assertSessionHasNoErrors();

        $permission = DB::table('leave_request_types')->where('code', 'permission')->value('id');
        $reason = DB::table('leave_reasons')->where('request_type_id', $permission)->value('id');
        $this->post('/admin/leave', [...$payload, 'request_type_id' => $permission, 'reason_id' => $reason])->assertSessionHasNoErrors();
        $permissionRequest = DB::table('leave_requests')->max('id');

        $this->get($calendar.'?month=2026-11')->assertOk()->assertSee('Noviembre 2026')
            ->assertViewHas('events', fn (array $events): bool => array_keys($events) === ['2026-11-30', '2026-12-01', '2026-12-02']);
        $this->get($calendar.'?'.http_build_query([
            'month' => '2026-12', 'area' => 'Operaciones', 'branch' => $vacation->branch_id,
            'type' => $payload['request_type_id'], 'reason' => $payload['reason_id'],
        ]))->assertOk()->assertSee('Ana Paz')->assertSee(route('admin.leave.show', $vacation->id));
        $this->get($calendar.'?month=2026-11&type=all&reason='.$reason)->assertOk()
            ->assertViewHas('events', fn (array $events): bool => $events['2026-11-27'][0]->id === $permissionRequest);
        $this->get($calendar.'?month=2026-12&area=Otra')->assertOk()->assertViewHas('events', []);
        $this->actingAs(User::factory()->create())->get($calendar)->assertForbidden();
    }

    public function test_leave_report_filters_absence_days_and_exports_the_same_rows(): void
    {
        [, $approver, $payload] = $this->fixture();
        $this->travelTo(now('America/La_Paz')->setDate(2026, 11, 26)->setTime(12, 0));
        $this->actingAs($approver)->post('/admin/leave', [
            ...$payload, 'start_date' => '2026-11-30', 'end_date' => '2026-12-02', 'half_days' => ['2026-12-01'],
        ])->assertSessionHasNoErrors();
        $vacation = DB::table('leave_requests')->sole();
        DB::table('leave_requests')->where('id', $vacation->id)
            ->update(['request_no' => '00000043', 'area_name' => 'Operaciones']);

        $permission = DB::table('leave_request_types')->where('code', 'permission')->value('id');
        $reason = DB::table('leave_reasons')->where('request_type_id', $permission)->value('id');
        $this->post('/admin/leave', [
            ...$payload, 'request_type_id' => $permission, 'reason_id' => $reason,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-01', 'half_days' => [],
            'start_time' => '08:00', 'end_time' => '09:30', 'applicant_comment' => 'Consulta externa',
        ])->assertSessionHasNoErrors();
        $permissionId = DB::table('leave_requests')->max('id');
        DB::table('leave_requests')->where('id', $permissionId)->update(['area_name' => 'Operaciones']);

        $this->get(route('admin.leave.report'))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->items()[0]->work_date === '2026-11-30');

        $filters = [
            'from' => '2026-12-01', 'to' => '2026-12-01', 'branch' => $vacation->branch_id,
            'area' => 'Operaciones', 'q' => 'ana paz',
        ];
        $this->get(route('admin.leave.report', $filters))->assertOk()
            ->assertSeeText('Operaciones')->assertSeeText('0.5 D')->assertSeeText('1 H 30 min')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 2);
        $this->get(route('admin.leave.report', [...$filters, 'area' => 'Otra']))
            ->assertOk()->assertSeeText('No se encontraron licencias');

        $download = $this->get(route('admin.leave.report.download', [...$filters, 'type' => $payload['request_type_id']]))
            ->assertOk()->assertDownload('licencias-2026-12-01-2026-12-01.xlsx');
        $this->assertInstanceOf(BinaryFileResponse::class, $download->baseResponse);
        $path = $download->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        try {
            $sheet = $reader->getSheetIterator()->current();
            $values = array_map(fn ($row) => $row->toArray(), iterator_to_array($sheet->getRowIterator(), false));
            $this->assertCount(2, $values);
            $this->assertSame('00000043', $values[1][3]);
            $this->assertSame('01/12/2026', $values[1][6]);
            $this->assertSame('0.5 D', $values[1][7]);
        } finally {
            $reader->close();
            unlink($path);
        }

        $this->post(route('admin.leave.cancel', $permissionId))->assertSessionHasNoErrors();
        $this->get(route('admin.leave.report', [...$filters, 'state' => 'cancelled']))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        $this->actingAs(User::factory()->create())->get(route('admin.leave.report', $filters))->assertForbidden();
        $this->get(route('admin.leave.report.download', $filters))->assertForbidden();
    }

    public function test_vacation_history_identifies_the_operator_and_system_movements(): void
    {
        [, $operator, $payload] = $this->fixture();
        $this->actingAs($operator)->post('/admin/leave', $payload)->assertSessionHasNoErrors();
        foreach (['OPENING_BALANCE', 'ANNIVERSARY_GRANT'] as $type) {
            DB::table('vacation_ledger')->insert([
                'employee_id' => $payload['employee_id'], 'entry_date' => '2026-11-01', 'recorded_at' => now(),
                'entry_type' => $type, 'delta_days' => '15.00', 'source_key' => $type,
            ]);
        }
        $this->get(route('admin.leave.vacation-history', ['employee' => $payload['employee_id']]))
            ->assertOk()->assertSeeText('Usuario')->assertSeeText('Sistema')->assertSeeText($operator->name)
            ->assertViewHas('movements', function ($movements) use ($operator) {
                $actors = $movements->getCollection()->pluck('actor_name', 'entry_type');

                return $actors['leave_approved'] === $operator->name
                    && $actors['OPENING_BALANCE'] === 'Sistema' && $actors['Vacacion anual'] === 'Sistema';
            });
    }

    public function test_vacation_report_requires_one_employee_and_displays_only_charged_dates_in_range(): void
    {
        [, $approver, $payload] = $this->fixture();
        $url = 'admin.leave.vacation-report';
        $filters = ['employee' => $payload['employee_id'], 'from' => '2026-12-01', 'to' => '2026-12-01'];
        $this->actingAs($approver)->get(route($url))->assertOk()->assertSee('Generar reporte')->assertDontSee('SALDO INICIAL')
            ->assertSee('dateTimePickerFormComponent')->assertDontSee('type="date"', false);
        $this->get(route('admin.leave.create'))->assertOk()->assertSee('dateTimePickerFormComponent')
            ->assertSee('name="start_date"', false)->assertSee('name="end_date"', false);
        \Livewire\Livewire::test(\App\Livewire\VacationHistoryFilters::class, ['filters' => [], 'report' => true])
            ->call('apply')->assertHasErrors(['data.employee', 'data.from', 'data.to'])
            ->set('data.from', '2026-12-02')->set('data.to', '2026-12-01')
            ->call('apply')->assertHasErrors(['data.to'])->assertSee('La fecha final debe ser igual o posterior')
            ->set('data.employee', $filters['employee'])->set('data.from', $filters['from'])->set('data.to', $filters['to'])
            ->call('apply')->assertHasNoErrors()->assertRedirect(route($url, $filters));
        $this->getJson(route($url, ['employee' => $payload['employee_id']]))->assertUnprocessable();
        $this->getJson(route($url, [...$filters, 'from' => '2026-12-02']))->assertUnprocessable();
        $this->getJson(route($url.'.download', [...$filters, 'employee' => 999999]))->assertUnprocessable();
        DB::table('vacation_ledger')->insert([
            'employee_id' => $payload['employee_id'], 'entry_date' => '2026-11-27', 'recorded_at' => now(),
            'entry_type' => 'OPENING_BALANCE', 'delta_days' => '15.00', 'source_key' => 'opening',
        ]);
        $this->post('/admin/leave', [
            ...$payload, 'start_date' => '2026-11-30', 'end_date' => '2026-12-02', 'half_days' => ['2026-12-01'],
            'applicant_comment' => 'Descanso solicitado',
        ])->assertSessionHasNoErrors();
        $this->get(route($url, $filters))->assertOk()->assertSee('Descanso solicitado')
            ->assertViewHas('rows', fn ($rows) => count($rows) === 2 && $rows[0][5] === 14.0
                && $rows[1][2] === '01/12/2026' && $rows[1][4] === 0.5 && $rows[1][5] === 13.5);
        $download = $this->get(route($url.'.download', $filters))->assertOk()->assertDownload();
        $this->assertStringStartsWith('PK', $download->streamedContent());
        $this->actingAs(User::factory()->create())->get(route($url, $filters))->assertForbidden();
    }

    private function fixture(): array
    {
        config(['workforce.company_code' => 'LATCO']);
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);
        $branch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'SCZ', 'name' => 'Santa Cruz']);
        $employee = DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => 'VAC001', 'document_type' => 'CI',
            'first_name' => 'Ana', 'first_surname' => 'Paz', 'status' => 'ACTIVE',
        ]);
        DB::table('employee_profiles')->insert(['employee_id' => $employee, 'full_name' => 'Ana Paz', 'branch_id' => $branch]);
        $this->seed(LeaveModuleSeeder::class);
        $approver = User::factory()->create(['active' => true]);
        $role = DB::table('roles')->insertGetId(['key' => 'leave-operator', 'name' => 'Operador de licencias']);
        foreach (['leave.view', 'leave.create', 'leave.decide'] as $permission) {
            DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => $permission]);
        }
        DB::table('role_user')->insert(['user_id' => $approver->id, 'role_id' => $role]);
        $type = DB::table('leave_request_types')->where('code', 'vacation')->value('id');

        return [$this->administrativeUser(), $approver, [
            'employee_id' => $employee, 'request_type_id' => $type,
            'reason_id' => DB::table('leave_reasons')->where('request_type_id', $type)->first()->id,
            'start_date' => '2026-11-27', 'end_date' => '2026-11-29',
            'half_days' => ['2026-11-27'],
        ]];
    }
}
