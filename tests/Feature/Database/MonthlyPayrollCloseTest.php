<?php

namespace Tests\Feature\Database;

use App\Livewire\MonthlyPayroll;
use App\Models\User;
use App\Services\CommissionWorkbook;
use App\Services\GeneratedPayrollWorkbook;
use App\Services\MinistryPayrollReport;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollWorkbook;
use App\Services\PayrollImportService;
use App\Services\PayrollSlip;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class MonthlyPayrollCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_links_to_the_special_afp_formulas_for_the_operating_company(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $url = route('admin.payroll.afp-formulas');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.payroll.index'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('12.71 %');

        DB::table('employees')->where('id', $employee)->update(['employee_code' => '17']);
        $month = route('admin.payroll.month.show', '2026-12');
        $this->get($month)->assertOk()->assertSee($url.'?month=2026-12');
        $this->post(route('admin.payroll.afp-formulas.store', $employee), [
            'month' => '2026-10', 'regime' => 'retired_suspended', 'evidence' => 'Formulario de prueba',
        ])->assertRedirect($url.'?month=2026-10');
        $this->get($url.'?month=2026-12')->assertOk()->assertSee($month)->assertSee('Demo Ana')
            ->assertSee('Total ganado × 2.71 % + máx(Total ganado − Bs 13.000, 0) × 1.15 %');
        DB::table('companies')->where('id', $company)->update(['code' => 'OTHER']);
        config(['workforce.company_code' => 'OTHER']);
        $this->get($url)->assertOk()->assertSee('Demo Ana');
    }

    public function test_afp_applies_progressive_tiers_to_current_earnings_and_keeps_retiree_rate(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-12');
        $examples = [
            ['009', '13000', '1652.30'],
            ['009', '15000', '1929.50'],
            ['009', '25000', '3315.50'],
            ['009', '35000', '5275.50'],
            ['009', '40337.73', '6934.47'],
            ['69', '15000', '1929.50'],
            ['40', '40337.73', '6934.47'],
            ['52', '4759.52', '604.93'],
        ];
        foreach ($examples as [$code, $salary, $expected]) {
            DB::table('employees')->where('id', $employee)->update(['employee_code' => $code]);
            $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', $salary);
            $this->assertSame($expected, $payroll->preview($company, $month)['rows'][0]['cells']['afp'], $code);
        }

        DB::table('employees')->where('id', $employee)->update(['employee_code' => '69']);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', '10000');
        $this->assertSame('1271.00', $payroll->preview($company, $month)['rows'][0]['cells']['afp']);
        DB::table('employee_pension_regimes')->insert([
            'employee_id' => $employee, 'effective_month' => '2026-12-01', 'retired' => true, 'contributes' => false,
        ]);
        foreach ([['45026.64', '3889.12'], ['6666', '180.65']] as [$salary, $expected]) {
            $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', $salary);
            $this->assertSame($expected, $payroll->preview($company, $month)['rows'][0]['cells']['afp']);
        }
        DB::table('companies')->where('id', $company)->update(['code' => 'OTHER']);
        $this->assertSame('180.65', $payroll->preview($company, $month)['rows'][0]['cells']['afp']);
    }

    public function test_pension_rate_accounts_for_age_and_documented_suspension(): void
    {
        $regimes = app(\App\Services\PensionRegime::class);
        $month = \Carbon\CarbonImmutable::parse('2026-12-01');
        $suspended = (object) ['retired' => true, 'contributes' => false, 'evidence' => 'Formulario de prueba'];
        $this->assertSame('12.71', $regimes->resolve(null, '1962-01-01', $month)['rate']);
        $this->assertSame('11.00', $regimes->resolve(null, '1961-12-13', $month)['rate']);
        $this->assertSame('2.71', $regimes->resolve($suspended, '1962-01-01', $month)['rate']);
        $this->assertSame('1.00', $regimes->resolve($suspended, '1961-12-13', $month)['rate']);
        $this->assertFalse($regimes->resolve($suspended, '1962-01-01', $month)['pending']);
    }

    public function test_open_payroll_advance_edits_update_the_employee_default_and_history(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-12');
        DB::table('employee_profiles')->insert(['employee_id' => $employee, 'advance_flag' => 'QUINCENAL', 'default_advance' => '50']);

        Livewire::actingAs($admin)->test(MonthlyPayroll::class, ['month' => '2026-12'])
            ->call('mountAction', 'editCell', ['employee' => $employee, 'field' => 'advance'])
            ->set('mountedActions.0.data.value', '125.50')->call('callMountedAction')->assertHasNoErrors();
        $this->assertDatabaseHas('employee_profiles', ['employee_id' => $employee, 'default_advance' => '125.50', 'advance_flag' => 'QUINCENAL']);
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'employee', 'entity_id' => $employee, 'actor_user_id' => $admin->id,
            'old_values_json->default_advance' => '50.00', 'new_values_json->default_advance' => '125.50',
        ]);
        $this->actingAs($admin)->get(route('admin.employees.show', $employee))->assertOk()->assertSee('125.50');
        $this->assertSame('125.50', $payroll->preview($company, $payroll->start('2026-11'))['rows'][0]['cells']['advance']);

        $payroll->saveInputs($company, $month, $employee, $admin->id, ['advance' => '0']);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'advance', null);
        $this->assertDatabaseHas('employee_profiles', ['employee_id' => $employee, 'default_advance' => '0.00']);
        $this->assertSame('0.00', $payroll->preview($company, $month)['rows'][0]['cells']['advance']);
    }

    public function test_monthly_history_shows_changed_cells_values_actor_and_month(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $december = $payroll->start('2026-12');
        $payroll->saveCell($company, $december, $employee, $admin->id, 'salary', '3500');
        $payroll->saveCell($company, $december, $employee, $admin->id, 'salary', null);
        $payroll->saveCell($company, $december, $employee, $admin->id, 'salary', null);
        $payroll->saveCell($company, $payroll->start('2026-11'), $employee, $admin->id, 'notes', 'Solo noviembre');

        $url = route('admin.payroll.month.history', '2026-12');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.payroll.month.show', '2026-12'))->assertOk()->assertSee($url);
        $response = $this->get($url)->assertOk()->assertSee($admin->name)->assertSee('Demo Ana')->assertSee('02/12/2026 12:00:00')
            ->assertDontSee('Solo noviembre');
        $history = $response->viewData('history');
        $this->assertSame(2, $history->total());
        $this->assertSame(['column' => 'HABER BASICO', 'before' => '3500.00', 'after' => '3000.00'], $history->items()[0]['changes']['salary']);
        $this->assertSame(['column' => 'HABER BASICO', 'before' => '3000.00', 'after' => '3500.00'], $history->items()[1]['changes']['salary']);
    }

    public function test_changing_an_employee_advance_replaces_only_matching_overrides_in_open_payroll(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $november = $payroll->start('2026-11');
        $december = $payroll->start('2026-12');
        $payroll->saveCell($company, $november, $employee, $admin->id, 'advance', '90');
        $payroll->saveCell($company, $december, $employee, $admin->id, 'advance', '40');
        $payroll->saveCell($company, $december, $employee, $admin->id, 'advance_flag', 'NA');
        $payroll->saveCell($company, $december, $employee, $admin->id, 'notes', 'Comentario del mes');
        DB::table('payroll_periods')->where('month', 11)->update(['status' => 'CLOSED']);

        $details = ['full_name' => 'Demo Ana', 'status' => 'ACTIVE', 'advance_flag' => 'QUINCENAL', 'default_advance' => '120'];
        $this->actingAs($admin)->put("/admin/employees/{$employee}", $details)->assertSessionHasNoErrors();
        $cells = $payroll->preview($company, $december)['rows'][0]['cells'];
        $this->assertSame('120.00', $cells['advance']);
        $this->assertSame('QUINCENAL', $cells['advance_flag']);
        $this->assertSame('Comentario del mes', $cells['notes']);
        $this->assertSame('90', DB::table('monthly_payroll_inputs as i')->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('p.month', 11)->value(DB::raw("i.inputs->>'advance'")));

        DB::table('monthly_payroll_inputs')->where('employee_id', $employee)
            ->where('period_id', DB::table('payroll_periods')->where('month', 12)->soleValue('id'))
            ->update(['inputs->advance' => '60']);
        $this->put("/admin/employees/{$employee}", $details)->assertSessionHasNoErrors();
        $this->assertSame('60', $payroll->preview($company, $december)['rows'][0]['cells']['advance']);
        $this->put("/admin/employees/{$employee}", [...$details, 'default_advance' => null])->assertSessionHasNoErrors();
        $this->assertSame('0', $payroll->preview($company, $december)['rows'][0]['cells']['advance']);
    }

    public function test_employee_status_controls_open_payroll_without_changing_closed_payroll(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $november = $payroll->start('2026-11');
        $december = $payroll->start('2026-12');
        DB::table('employees')->where('id', $employee)->update(['termination_date' => '2026-12-30']);
        $payroll->close($company, $november, $admin->id, $payroll->fingerprint($payroll->preview($company, $november)));
        $detail = route('admin.employees.show', $employee);
        $status = route('admin.employees.status', $employee);
        $this->actingAs($admin)->get($detail)->assertOk()->assertSee('Inactivar empleado');
        $this->patch($status, ['status' => 'INACTIVE'])->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->get($detail)->assertOk()->assertSee('Activar empleado');
        $this->assertSame([], $payroll->preview($company, $december)['rows']);
        $this->assertSame($employee, $payroll->preview($company, $november)['rows'][0]['employee_id']);
        $this->patch($status, ['status' => 'ACTIVE'])->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertSame($employee, $payroll->preview($company, $december)['rows'][0]['employee_id']);
    }

    public function test_employee_can_be_removed_and_restored_only_in_the_selected_payroll(): void
    {
        $this->freezeAt('2026-12-02 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $november = $payroll->start('2026-11');
        $december = $payroll->start('2026-12');
        $payroll->saveCell($company, $november, $employee, $admin->id, 'salary', '3500');
        $component = Livewire::actingAs($admin)->test(MonthlyPayroll::class, ['month' => '2026-11']);
        $component->assertDontSee('Volver a agregar empleado')
            ->call('mountAction', 'excludeEmployee', ['employee' => $employee])
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('Volver a agregar empleado')->assertDontSee('Quitar de la planilla');
        $this->assertSame([], $payroll->preview($company, $november)['rows']);
        $this->assertSame($employee, $payroll->preview($company, $december)['rows'][0]['employee_id']);
        $this->assertSame([$employee], array_keys($payroll->excludedEmployees($company, $november)));
        $this->assertSame([], $payroll->excludedEmployees($company, $december));
        $component->call('mountAction', 'restoreEmployee')
            ->set('mountedActions.0.data.employee', $employee)
            ->call('callMountedAction')->assertHasNoErrors()->assertDontSee('Volver a agregar empleado');
        $this->assertSame('3500.00', $payroll->preview($company, $november)['rows'][0]['cells']['basic']);
        $this->assertDatabaseCount('payroll_employee_exclusions', 0);
        $this->expectException(ValidationException::class);
        $payroll->setEmployeeExcluded($company, $november, $employee, $admin->id, false);
    }

    public function test_monthly_cell_overrides_recalculate_dependents_and_employee_advance_sets_defaults(): void
    {
        $this->freezeAt('2026-11-29 16:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $this->assertSame('381.30', $payroll->preview($company, $month)['rows'][0]['cells']['afp']);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', '15000');
        DB::table('monthly_payroll_inputs')->where('employee_id', $employee)->update([
            'inputs' => json_encode([
                'salary' => '15000', 'basic' => '1', 'gross' => '1', 'afp' => '1', 'deductions' => '1', 'net' => '1',
                'rc_iva' => '25.50', 'other' => '35.00', 'advance' => '100',
            ], JSON_THROW_ON_ERROR),
        ]);
        $cells = $payroll->preview($company, $month)['rows'][0]['cells'];
        $this->assertSame('15000.00', $cells['basic']);
        $this->assertSame('15000.00', $cells['gross']);
        $this->assertSame('1929.50', $cells['afp']);
        $this->assertSame('2090.00', $cells['deductions']);
        $this->assertSame('12910.00', $cells['net']);
        DB::table('monthly_payroll_inputs')->where('employee_id', $employee)->delete();

        $this->actingAs($admin)->get("/admin/employees/{$employee}/edit")->assertOk()
            ->assertSee('Tipo de anticipo')->assertSee('Quincena')
            ->assertSee('type="radio" name="advance_flag" value="NA"', escape: false)
            ->assertSee('type="radio" name="advance_flag" value="QUINCENAL"', escape: false);
        $this->put("/admin/employees/{$employee}", [
            'full_name' => 'Demo Ana', 'status' => 'ACTIVE', 'advance_flag' => 'INVALIDO',
        ])->assertSessionHasErrors('advance_flag');
        $this->put("/admin/employees/{$employee}", [
            'full_name' => 'Demo Ana', 'status' => 'ACTIVE', 'advance_flag' => 'NA',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employee_profiles', ['employee_id' => $employee, 'advance_flag' => 'NA']);
        $this->put("/admin/employees/{$employee}", [
            'full_name' => 'Demo Ana', 'status' => 'ACTIVE', 'advance_flag' => 'QUINCENAL', 'default_advance' => '100',
        ])->assertSessionHasNoErrors();
        $cells = $payroll->preview($company, $month)['rows'][0]['cells'];
        $this->assertSame('QUINCENAL', $cells['advance_flag']);
        $this->assertSame('100.00', $cells['advance']);

        $this->put("/admin/employees/{$employee}", [
            'full_name' => 'Demo Ana', 'status' => 'ACTIVE', 'advance_flag' => '',
        ])->assertSessionHasErrors('advance_flag');
        $this->assertDatabaseHas('employee_profiles', ['employee_id' => $employee, 'advance_flag' => 'QUINCENAL']);
        $this->put("/admin/employees/{$employee}", [
            'full_name' => 'Demo Ana', 'status' => 'ACTIVE',
        ])->assertSessionHasNoErrors();

        $component = Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->assertDontSee('workforce-payroll-row-actions')
            ->assertDontSee('Editar APORTE AFP');
        $payroll->saveCell($company, $month, $employee, $admin->id, 'advance', '0');
        $component->call('mountAction', 'editCell', ['employee' => $employee, 'field' => 'advance_flag'])
            ->assertSchemaComponentExists('value', checkComponentUsing: fn (ToggleButtons $field): bool => $field->isGrouped()
                && $field->getOptions() === ['NA' => 'NA', 'QUINCENAL' => 'Quincena'])
            ->assertSet('mountedActions.0.data.value', 'QUINCENAL')
            ->set('mountedActions.0.data.value', 'INVALIDO')->call('callMountedAction')
            ->assertHasErrors(['mountedActions.0.data.value' => 'in'])
            ->set('mountedActions.0.data.value', 'NA')->call('callMountedAction')->assertHasNoErrors();
        $component->call('mountAction', 'editCell', ['employee' => $employee, 'field' => 'advance_flag'])
            ->assertSet('mountedActions.0.data.value', 'NA')->call('unmountAction');
        $payroll->saveCell($company, $month, $employee, $admin->id, 'name', 'Nombre corregido');
        $payroll->saveInputs($company, $month, $employee, $admin->id, ['advance' => '0', 'paid_days' => '15']);
        $row = $payroll->preview($company, $month)['rows'][0];
        $this->assertSame('Nombre corregido', $row['cells']['name']);
        $this->assertSame('NA', $row['cells']['advance_flag']);
        $this->assertSame('190.65', $row['cells']['afp']);
        $this->assertSame('1309.35', $row['cells']['net']);
        $this->assertSame('0', $row['cells']['seniority_percent']);
        $this->assertSame([], $row['issues']);

        $payroll->saveCell($company, $month, $employee, $admin->id, 'advance', null);
        $cells = $payroll->preview($company, $month)['rows'][0]['cells'];
        $this->assertSame('190.65', $cells['afp']);
        $this->assertSame('0.00', $cells['advance']);
        $this->assertSame('1309.35', $cells['net']);
    }

    public function test_live_recalculation_opening_history_and_confirmed_snapshot(): void
    {
        $this->freezeAt('2026-11-29 16:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee, $importedRun] = $this->opening($admin);
        DB::table('employees')->where('id', $employee)->update(['hire_date' => null]);
        DB::table('employees')->insert([
            'company_id' => $company, 'employee_code' => '010', 'document_type' => 'CI', 'first_name' => 'Empleado inactivo',
            'first_surname' => 'Demo', 'status' => 'INACTIVE', 'hire_date' => '2020-01-01',
        ]);
        $this->actingAs($admin)->get('/admin/payroll')->assertOk()
            ->assertSee('Mes actual')->assertSee('Sin cerrar')->assertSee('/admin/payroll/month/2026-11')
            ->assertDontSee('LIQUIDO PAGABLE');
        $this->get('/admin/payroll/month/2026-11')->assertOk()
            ->assertSee('workforce-payroll-screen')->assertDontSee('Historial de importaciones')
            ->assertSee('En vivo')->assertSee('Falta la fecha de ingreso')->assertDontSee('Empleado inactivo');

        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $pending = $payroll->preview($company, $month);
        Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->call('mountAction', 'closeMonth', ['fingerprint' => $payroll->fingerprint($pending)])
            ->call('callMountedAction')->assertSee('Falta la fecha de ingreso');
        $this->assertDatabaseCount('payroll_runs', 1);

        DB::table('employees')->where('id', $employee)->update(['hire_date' => '2022-01-01']);
        $component = Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->call('mountAction', 'editInputs', ['employee' => $employee])
            ->set('mountedActions.0.data.extra_hours', '4')
            ->set('mountedActions.0.data.rc_iva', '75')
            ->call('callMountedAction')->assertHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'monthly_payroll_input', 'action' => 'update']);

        $before = $payroll->preview($company, $month);
        $cell = $before['rows'][0]['cells'];
        $this->assertSame('3000.00', $cell['basic']);
        $this->assertSame('5', $cell['seniority_percent']);
        $this->assertSame('495.00', $cell['seniority']);
        $this->assertSame('100.00', $cell['extra_pay']);
        $this->assertSame('3595.00', $cell['gross']);
        $this->assertSame('456.92', $cell['afp']);

        $component->call('mountAction', 'closeMonth', ['fingerprint' => $payroll->fingerprint($before)])
            ->assertSet('mountedActions.0.name', 'closeMonth');
        $this->assertStringContainsString('Al confirmar, se fijarán los importes',
            (string) $component->instance()->getMountedAction()->getModalDescription());
        $branch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'CBBA', 'name' => 'Cochabamba']);
        $otherBranch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'LP', 'name' => 'La Paz']);
        DB::table('employee_profiles')->insert(['employee_id' => $employee, 'branch_id' => $branch]);
        DB::table('employees')->where('id', $employee)->update(['identity_document' => '10009']);
        DB::table('non_working_days')->insert([
            ['company_id' => $company, 'branch_id' => $branch, 'calendar_date' => '2026-11-14', 'label' => 'Feriado local', 'day_type' => 'holiday', 'affects_attendance' => true],
            ['company_id' => $company, 'branch_id' => null, 'calendar_date' => '2026-11-20', 'label' => 'Feriado general', 'day_type' => 'holiday', 'affects_attendance' => true],
            ['company_id' => $company, 'branch_id' => $otherBranch, 'calendar_date' => '2026-11-23', 'label' => 'Feriado de otra sucursal', 'day_type' => 'holiday', 'affects_attendance' => true],
        ]);
        $attendance = DB::table('attendance_months')->insertGetId([
            'company_id' => $company, 'month_start' => '2026-11-01', 'through_date' => '2026-11-05',
            'imported_by' => $admin->id, 'imported_at' => now(), 'source_rows' => 5, 'stored_events' => 5, 'identity_warnings' => 0,
        ]);
        foreach (['present', 'absent', 'present', 'present', 'review'] as $index => $status) {
            DB::table('attendance_days')->insert([
                'employee_id' => $employee, 'attendance_month_id' => $attendance, 'work_date' => '2026-11-0'.($index + 1),
                'status' => $status, 'late_minutes' => $status === 'present' ? 15 : 0,
            ]);
        }
        $component->call('callMountedAction')->assertSee('Asistencia hasta el 2026-11-05');
        $this->assertDatabaseCount('payroll_runs', 1);
        $updated = $payroll->preview($company, $month);
        $this->assertSame(23, $updated['rows'][0]['attendance_workdays']);
        $this->assertSame('256.30', $updated['rows'][0]['attendance_discount']);
        $this->assertSame('100.00', $updated['rows'][0]['cells']['absence_discount']);
        $this->assertSame('156.30', $updated['rows'][0]['cells']['other']);
        $this->assertSame('2806.78', $updated['rows'][0]['cells']['net']);
        $this->assertSame(1, $updated['review']);

        $payroll->saveCell($company, $month, $employee, $admin->id, 'other', '0');
        $withOverride = $payroll->preview($company, $month)['rows'][0]['cells'];
        $this->assertSame('100.00', $withOverride['absence_discount']);
        $this->assertSame('631.92', $withOverride['deductions']);
        $this->assertSame('2963.08', $withOverride['net']);
        $component->call('mountAction', 'editCell', ['employee' => $employee, 'field' => 'absence_discount'])
            ->set('mountedActions.0.data.value', '75.50')->call('callMountedAction')->assertHasNoErrors();
        $edited = $payroll->preview($company, $month)['rows'][0]['cells'];
        $this->assertSame('75.50', $edited['absence_discount']);
        $this->assertSame('607.42', $edited['deductions']);
        $this->assertSame('2987.58', $edited['net']);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'absence_discount', null);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'other', null);

        $component->call('mountAction', 'closeMonth', ['fingerprint' => $payroll->fingerprint($updated)]);
        $this->assertStringContainsString('Días por revisar: 1',
            (string) $component->instance()->getMountedAction()->getModalDescription());
        $component->call('callMountedAction')->assertSee('Planilla cerrada');
        $this->get('/admin/payroll')->assertOk()->assertSee('Cerrado')->assertDontSee('LIQUIDO PAGABLE');
        $this->get('/admin/payroll/month/2026-11')->assertOk()->assertSee('DESCUENTO POR FALTAS')->assertSee('2806.78')
            ->assertSee('Generar boletas PDF')->assertDontSee('Novedades');
        $this->assertDatabaseHas('payroll_runs', ['run_version' => 2, 'status' => 'CLOSED', 'source_import_batch_id' => null]);
        $this->assertDatabaseHas('payroll_runs', ['id' => $importedRun, 'status' => 'DRAFT']);
        $this->assertDatabaseHas('payroll_periods', ['status' => 'CLOSED', 'closed_by_user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'payroll_period', 'action' => 'close']);

        $component->call('mountAction', 'closeMonth', ['fingerprint' => $payroll->fingerprint($updated)])
            ->call('callMountedAction');
        $this->assertDatabaseCount('payroll_runs', 2);
        $closedRows = $payroll->preview($company, $month)['rows'];
        $this->assertEquals($updated['rows'], $closedRows);
        DB::table('attendance_days')->where('employee_id', $employee)->update(['status' => 'present', 'late_minutes' => 0]);
        DB::table('employees')->where('id', $employee)->update(['first_name' => 'Cambio posterior']);
        $this->assertSame($closedRows, $payroll->preview($company, $month)['rows']);

        $route = route('admin.payroll.slips', $payroll->preview($company, $month)['closed_run_id']);
        foreach ([['scope' => 'selected', 'employees' => [$employee]], ['scope' => 'all']] as $selection) {
            $pdf = $this->post($route, $selection)->assertOk()->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Cache-Control', 'no-store, private')->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertMatchesRegularExpression('~/MediaBox\s*\[0(?:\.0+)?\s+0(?:\.0+)?\s+396(?:\.0+)?\s+612(?:\.0+)?\]~', $pdf);
            $this->assertSame(1, preg_match_all('~\/Type\s*\/Page\b~', $pdf));
        }
        $this->post($route, ['scope' => 'selected', 'employees' => [PHP_INT_MAX]])
            ->assertSessionHasErrors('employees', null, 'payroll_slips');
        $this->post(route('admin.payroll.slips', $importedRun), ['scope' => 'all'])->assertNotFound();

        $download = $this->get('/admin/payroll/month/2026-11/report')->assertOk()->assertDownload('planilla-2026-11.xlsx');
        $response = $download->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $path = $response->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        try {
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
            $this->assertCount(37, $rows[0]);
            $this->assertSame('CODIGO DE EMPLEADO', $rows[0][1]);
            $this->assertSame('DESCUENTO POR FALTAS', $rows[0][31]);
            $this->assertEquals(100.00, $rows[1][31]);
            $this->assertEquals(100.00, $rows[2][31]);
            $this->assertSame('LIQUIDO PAGABLE', $rows[0][35]);
            $this->assertEquals(2806.78, $rows[1][35]);
            $this->assertEquals(2806.78, $rows[2][35]);

            $readBack = app(MonthlyPayrollWorkbook::class)->read($path)['rows'][0];
            $this->assertSame('100.00', $readBack['cells']['absence_discount']);
            $this->assertSame('156.3000', $readBack['historical']['otros_descuentos']);
            $this->assertSame('2806.7800', $readBack['historical']['liquido_pagable']);
        } finally {
            $reader->close();
            unlink($path);
        }
        $this->assertSame('original workbook', $this->get("/admin/payroll/{$importedRun}/report")
            ->assertDownload('original.xlsx')->streamedContent());
    }

    public function test_previous_month_closes_through_day_five_and_expired_month_rejects_writes(): void
    {
        $this->freezeAt('2026-12-05 23:59:59');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $november = $payroll->start('2026-11');
        $october = $payroll->start('2026-10');
        $payroll->saveCell($company, $november, $employee, $admin->id, 'hire_date', '2021-11-30');
        $open = $payroll->preview($company, $november);
        $this->assertSame('open', $open['status']);
        $this->assertSame('1089.00', $open['rows'][0]['cells']['seniority']);
        $this->assertSame('519.71', $open['rows'][0]['cells']['afp']);
        $payroll->saveCell($company, $november, $employee, $admin->id, 'hire_date', '2021-12-01');
        DB::table('monthly_payroll_inputs')->where('employee_id', $employee)
            ->update(['inputs->seniority' => '825.00']);
        DB::table('monthly_payroll_inputs')->where('employee_id', $employee)
            ->update(['inputs->seniority_percent' => '11']);
        $this->assertSame('495.00', $payroll->preview($company, $november)['rows'][0]['cells']['seniority']);
        $payroll->saveInputs($company, $november, $employee, $admin->id, ['paid_days' => '15']);
        $open = $payroll->preview($company, $november);
        $this->assertSame('1500.00', $open['rows'][0]['cells']['basic']);
        $payroll->close($company, $november, $admin->id, $payroll->fingerprint($open));
        $this->assertSame('closed', $payroll->preview($company, $november)['status']);
        $this->assertSame('expired', $payroll->preview($company, $october)['status']);
        $december = $payroll->start('2026-12');
        $payroll->saveInputs($company, $december, $employee, $admin->id, ['extra_hours' => '1']);

        $this->freezeAt('2027-01-06 00:00:00');
        $this->actingAs($admin)->get('/admin/payroll')->assertOk()
            ->assertSeeInOrder(['Enero de 2027', 'Sin cerrar', 'Diciembre de 2026', 'Vencido', 'Noviembre de 2026', 'Cerrado']);
        $this->actingAs($admin)->get('/admin/payroll?month=2026-12')->assertRedirect('/admin/payroll/month/2026-12');
        $this->get('/admin/payroll/month/2026-12')->assertOk()->assertSee('Vencido — pendiente de regularización');
        $this->expectException(ValidationException::class);
        $payroll->saveInputs($company, $december, $employee, $admin->id, ['paid_days' => '10']);
    }

    public function test_seniority_percent_changes_at_each_completed_service_threshold(): void
    {
        $this->freezeAt('2026-11-28 10:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');

        $steps = [2 => '5', 5 => '11', 8 => '18', 11 => '26', 15 => '34', 20 => '42', 25 => '50'];
        $previousPercent = '0';
        foreach ($steps as $years => $percent) {
            $year = 2026 - $years;
            DB::table('employees')->where('id', $employee)->update(['hire_date' => "$year-12-01"]);
            $this->assertSame($previousPercent, $payroll->preview($company, $month)['rows'][0]['cells']['seniority_percent']);

            DB::table('employees')->where('id', $employee)->update(['hire_date' => "$year-11-30"]);
            $this->assertSame($percent, $payroll->preview($company, $month)['rows'][0]['cells']['seniority_percent']);
            $previousPercent = $percent;
        }

        $this->assertFalse(GeneratedPayrollWorkbook::isEditable('seniority_percent'));
    }

    public function test_reopen_permission_applies_to_an_expired_month_and_requires_a_reason(): void
    {
        $this->freezeAt('2026-12-08 12:00:00');
        $admin = $this->administrativeUser();
        [$company] = $this->opening($admin);
        $viewer = User::factory()->create(['name' => 'Operador de planillas']);
        $role = DB::table('roles')->insertGetId(['key' => 'payroll-operator', 'name' => 'Operador de planillas']);
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $viewer->id]);
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'payroll.view']);

        $this->actingAs($viewer)->get('/admin/payroll/month/2026-11')->assertOk()->assertDontSee('Reabrir planilla');
        Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->call('mountAction', 'reopenMonth')->assertSet('mountedActions.0.name', null);

        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'payroll.reopen']);
        $this->get('/admin/payroll/month/2026-11')->assertOk()->assertSee('Reabrir planilla');
        Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->call('mountAction', 'reopenMonth')->call('callMountedAction')
            ->assertHasErrors(['mountedActions.0.data.reason' => 'required'])
            ->set('mountedActions.0.data.reason', 'Corregir las marcaciones')
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('Reabierta')->assertSee('Corregir las marcaciones')->assertSee('Operador de planillas');

        $period = DB::table('payroll_periods')->where(['company_id' => $company, 'month' => 11])->first();
        $this->assertSame('REOPENED', $period->status);
        $event = DB::table('audit_logs')->where(['entity_type' => 'payroll_period', 'entity_id' => $period->id, 'action' => 'reopen'])->sole();
        $this->assertEquals($viewer->id, $event->actor_user_id);
        $this->assertSame('EXPIRED', json_decode($event->old_values_json, true)['status']);
        $this->assertSame('Corregir las marcaciones', json_decode($event->new_values_json, true)['reason']);
    }

    public function test_admin_can_reopen_a_closed_month_and_close_a_new_version_after_the_deadline(): void
    {
        $this->freezeAt('2026-11-30 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $payroll->close($company, $month, $admin->id, $payroll->fingerprint($payroll->preview($company, $month)));
        $firstRun = $payroll->preview($company, $month)['closed_run_id'];
        $firstItems = DB::table('payroll_items')->where('run_id', $firstRun)->pluck('snapshot_json')->all();

        $this->freezeAt('2026-12-08 12:00:00');
        $this->actingAs($admin)->get('/admin/payroll/month/2026-11')->assertOk()->assertSee('Reabrir planilla');
        Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->call('mountAction', 'reopenMonth')->set('mountedActions.0.data.reason', 'Ajustar el haber básico')
            ->call('callMountedAction')->assertHasNoErrors()->assertSee('Reabierta');
        $this->get('/admin/payroll')->assertOk()->assertSee('Reabierta');

        $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', '3200');
        $payroll->close($company, $month, $admin->id, $payroll->fingerprint($payroll->preview($company, $month)));
        $closed = $payroll->preview($company, $month);
        $this->assertSame('closed', $closed['status']);
        $this->assertSame('3200.00', $closed['rows'][0]['cells']['basic']);
        $this->assertNotSame($firstRun, $closed['closed_run_id']);
        $this->assertSame($firstItems, DB::table('payroll_items')->where('run_id', $firstRun)->pluck('snapshot_json')->all());
    }

    public function test_commissions_replace_the_previous_file_preserving_manual_bonuses_and_history(): void
    {
        $this->freezeAt('2026-11-29 16:00:00');
        $admin = $this->administrativeUser(['name' => 'Primera administradora']);
        [$company, $employee] = $this->opening($admin);
        foreach (['010', '11', '12'] as $code) {
            $id = DB::table('employees')->insertGetId([
                'company_id' => $company, 'employee_code' => $code, 'document_type' => 'CI',
                'first_name' => 'Empleado '.$code, 'first_surname' => 'Demo', 'status' => 'ACTIVE', 'hire_date' => '2025-01-01',
            ]);
            DB::table('employee_profiles')->insert(['employee_id' => $id, 'reported_salary' => '3000.00']);
        }
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $payroll->saveInputs($company, $month, $employee, $admin->id, ['other_bonuses' => '75.00', 'notes' => 'Se conserva']);

        $url = '/admin/payroll/month/2026-11';
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Subir documento de comisiones');
        $first = $this->commissionFile('primero.xlsx', [['009', 100.005], ['010', 225]]);
        config(['livewire.temporary_file_upload.cleanup' => false]);
        FileUploadConfiguration::storage();
        $paths = (new FileUploadController)->validateAndStore([$first], FileUploadConfiguration::disk());
        Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->call('mountAction', 'uploadCommissions')
            ->call('_finishUpload', 'mountedActions.0.data.file', $paths->all(), true)
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('Subir otro documento de comisiones')->assertSee('primero.xlsx')->assertSee('100.01');
        $rows = array_column(array_column($payroll->preview($company, $month)['rows'], 'cells'), null, 'code');
        $this->assertSame('3100.01', $rows['009']['gross']);
        $this->assertSame('225.00', $rows['010']['other_bonuses']);

        Livewire::test(MonthlyPayroll::class, ['month' => '2026-11'])
            ->assertSee('Editar OTROS BONOS')
            ->call('mountAction', 'editCell', ['employee' => $employee, 'field' => 'other_bonuses'])
            ->set('mountedActions.0.data.value', '150.00')
            ->call('callMountedAction')->assertHasNoErrors();
        $rows = array_column(array_column($payroll->preview($company, $month)['rows'], 'cells'), null, 'code');
        $this->assertSame('150.00', $rows['009']['other_bonuses']);
        $this->assertSame('3150.00', $rows['009']['gross']);

        $payroll->saveCell($company, $month, $employee, $admin->id, 'other_bonuses', null);
        $rows = array_column(array_column($payroll->preview($company, $month)['rows'], 'cells'), null, 'code');
        $this->assertSame('100.01', $rows['009']['other_bonuses']);

        $secondEmployee = (int) DB::table('employees')->where('employee_code', '010')->soleValue('id');
        try {
            $payroll->saveCell($company, $month, $secondEmployee, $admin->id, 'other_bonuses', '200.00');
            $this->fail('El total inferior a la comisión debía rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('other_bonuses', $exception->errors());
        }
        $payroll->saveCell($company, $month, $secondEmployee, $admin->id, 'other_bonuses', '250.00');
        $rows = array_column(array_column($payroll->preview($company, $month)['rows'], 'cells'), null, 'code');
        $this->assertSame('250.00', $rows['010']['other_bonuses']);

        $secondAdmin = $this->administrativeUser(['name' => 'Segundo administrador']);
        $this->freezeAt('2026-11-29 17:15:00');
        $this->actingAs($secondAdmin);
        $second = $this->commissionFile('reemplazo.xlsx', [['010', 0], [11, 127.345], [12, 500]]);
        $payroll->importCommissions($second, $company, $month, $secondAdmin->id);
        $preview = $payroll->preview($company, $month);
        $rows = array_column(array_column($preview['rows'], 'cells'), null, 'code');
        $this->assertSame('75.00', $rows['009']['other_bonuses']);
        $this->assertSame('Se conserva', $rows['009']['notes']);
        $this->assertSame('0.00', $rows['010']['other_bonuses']);
        $this->assertSame('127.35', $rows['11']['other_bonuses']);
        $history = DB::table('import_batches')->where('import_type', PayrollImportService::COMMISSIONS)->orderBy('id')->get();
        $this->assertSame([$admin->id, $secondAdmin->id], $history->pluck('actor_user_id')->all());
        foreach ($history as $batch) {
            Storage::disk('local')->assertExists($batch->storage_path);
        }
        $this->get($url)->assertOk()->assertSeeInOrder(['reemplazo.xlsx', 'Segundo administrador', '29/11/2026 17:15', 'Vigente',
            'primero.xlsx', 'Primera administradora', '29/11/2026 16:00', 'Reemplazado']);

        foreach ([[['009', 100], ['009', 1]], [['010', 100], ['no-existe', 1]], [['010', 100], ['009', 'incorrecto']]] as $invalidRows) {
            $invalid = $this->commissionFile('invalido.xlsx', $invalidRows);
            try {
                $payroll->importCommissions($invalid, $company, $month, $secondAdmin->id);
                $this->fail('La carga inválida debía rechazarse.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }
        }
        $this->assertSame($preview['rows'], $payroll->preview($company, $month)['rows']);
        $this->assertCount(2, $payroll->commissionHistory($company, $month));

        $download = $this->get($url.'/report')->assertDownload('planilla-2026-11.xlsx')->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $download);
        $reader = new Reader;
        $path = $download->getFile()->getPathname();
        $reader->open($path);
        try {
            $exported = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $exported[] = $row->toArray();
                }
            }
            $column = array_search(GeneratedPayrollWorkbook::COLUMNS['other_bonuses'], $exported[0], true);
            $this->assertNotFalse($column);
            $this->assertEquals(127.35, array_column($exported, null, 1)['11'][$column]);
        } finally {
            $reader->close();
            unlink($path);
        }

        $thirdEmployee = (int) DB::table('employees')->where('employee_code', '11')->soleValue('id');
        $payroll->saveCell($company, $month, $thirdEmployee, $secondAdmin->id, 'other_bonuses', '177.35');
        $preview = $payroll->preview($company, $month);
        $payroll->close($company, $month, $secondAdmin->id, $payroll->fingerprint($preview));
        $run = $payroll->preview($company, $month)['closed_run_id'];
        $slips = array_column(array_column(app(PayrollSlip::class)->rows($run), 'cells'), null, 'code');
        $this->assertArrayNotHasKey('commissions', $slips['009']);
        $this->assertSame('75.00', $slips['009']['other_bonuses']);
        $this->assertSame('0.00', $slips['010']['commissions']);
        $this->assertSame('0.00', $slips['010']['other_bonuses']);
        $this->assertSame('127.35', $slips['11']['commissions']);
        $this->assertSame('50.00', $slips['11']['other_bonuses']);
        $this->assertSame('500.00', $slips['12']['commissions']);
        $this->assertSame('0.00', $slips['12']['other_bonuses']);
        $this->get($url)->assertOk()->assertSee('Historial de comisiones')->assertSee('reemplazo.xlsx')
            ->assertDontSee('Subir otro documento de comisiones');
        $this->expectExceptionMessage('El período ya se cerró.');
        $payroll->importCommissions($second, $company, $month, $secondAdmin->id);
    }

    public function test_commissions_follow_the_previous_month_deadline(): void
    {
        $this->freezeAt('2026-12-05 23:59:59');
        $admin = $this->administrativeUser();
        [$company] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $file = $this->commissionFile('comisiones.xlsx', [['009', 150]]);
        $this->actingAs($admin)->get('/admin/payroll/month/2026-11')->assertOk()->assertSee('Subir documento de comisiones');
        $payroll->importCommissions($file, $company, $month, $admin->id);

        $this->freezeAt('2026-12-06 00:00:00');
        $this->get('/admin/payroll/month/2026-11')->assertOk()
            ->assertSee('comisiones.xlsx')->assertDontSee('Subir otro documento de comisiones');
        $this->expectExceptionMessage('El período está fuera del plazo de edición y cierre.');
        $payroll->importCommissions($file, $company, $month, $admin->id);
    }

    public function test_supplied_commission_workbook_rejects_the_duplicate_rows(): void
    {
        $path = base_path('resources/excel/FORMATO DE COMSIONES (2).xlsx');
        if (! is_file($path)) {
            $this->markTestSkipped('El archivo original se conserva fuera del repositorio.');
        }
        $this->expectExceptionMessage('Filas 21 y 22');
        app(CommissionWorkbook::class)->read($path);
    }

    public function test_view_only_user_cannot_submit_edit_or_close_or_download(): void
    {
        $this->freezeAt('2026-11-28 10:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $viewer = User::factory()->create();
        $role = DB::table('roles')->insertGetId(['key' => 'payroll-reader', 'name' => 'Consulta de planillas']);
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'payroll.view']);
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $viewer->id]);
        $this->actingAs($viewer)->get('/admin/payroll/month/2026-11')->assertOk()->assertSee('En vivo')
            ->assertDontSee('Cerrar mes')->assertDontSee('Novedades')->assertDontSee('LIQUIDO PAGABLE')
            ->assertDontSee('Subir documento de comisiones')->assertDontSee('Historial de comisiones');
        $this->get('/admin/payroll/month/2026-11/report')->assertForbidden();

        $livewire = Livewire::test(MonthlyPayroll::class, ['month' => '2026-11']);
        $livewire->call('mountAction', 'editInputs', ['employee' => $employee])->assertSet('mountedActions.0.name', null);
        $livewire->call('mountAction', 'editCell', ['employee' => $employee, 'field' => 'salary'])->assertSet('mountedActions.0.name', null);
        $livewire->call('mountAction', 'uploadCommissions')->assertSet('mountedActions.0.name', null);
        $livewire->call('mountAction', 'closeMonth', ['fingerprint' => $payroll->fingerprint($payroll->preview($company, $month))])
            ->assertSet('mountedActions.0.name', null);
        $this->assertDatabaseCount('monthly_payroll_inputs', 0);
        $this->assertDatabaseCount('payroll_runs', 1);
    }

    public function test_december_retains_salary_precision_through_monthly_edits_and_close(): void
    {
        $this->freezeAt('2026-12-10 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-12');
        DB::table('employee_profiles')->updateOrInsert(['employee_id' => $employee], ['reported_salary' => '4653.705']);
        $cells = $payroll->preview($company, $month)['rows'][0]['cells'];
        $this->assertSame('4653.705', $cells['salary']);
        $this->assertSame('591.49', $cells['afp']);
        $this->assertSame('4062.22', $cells['net']);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', '4653.7049');
        $this->assertSame('4653.7049', $payroll->preview($company, $month)['rows'][0]['cells']['salary']);
        $payroll->saveCell($company, $month, $employee, $admin->id, 'salary', null);
        DB::table('employee_profiles')->where('employee_id', $employee)->update(['reported_salary' => '4653.71']);
        $preview = $payroll->preview($company, $month);
        $this->assertSame('4653.71', $preview['rows'][0]['cells']['salary']);
        $payroll->close($company, $month, $admin->id, $payroll->fingerprint($preview));
        $closed = $payroll->preview($company, $month);
        $this->assertEquals($preview['rows'], $closed['rows']);
        $this->assertDatabaseHas('payroll_runs', ['id' => $closed['closed_run_id'], 'calculation_config_json->formula_version' => 6]);
    }

    public function test_ministry_report_exports_the_closed_snapshot_without_validation(): void
    {
        $this->freezeAt('2026-11-30 12:00:00');
        $admin = $this->administrativeUser();
        [$company, $employee] = $this->opening($admin);
        DB::table('employees')->where('id', $employee)->update([
            'identity_document' => '0123456', 'identity_complement' => '1A',
            'date_of_birth' => '1990-07-02', 'nationality' => 'BOLIVIA',
        ]);
        $branch = DB::table('branches')->insertGetId([
            'company_id' => $company, 'code' => 'CBBA', 'name' => 'Cochabamba', 'ministry_ovt_code' => '3',
        ]);
        DB::table('employee_profiles')->insert(['employee_id' => $employee, 'sex' => 'F', 'branch_id' => $branch]);
        DB::table('payroll_periods')->where(['company_id' => $company, 'year' => 2026, 'month' => 11])
            ->update(['ministry_paid_hours' => '8.00']);
        $url = route('admin.payroll.ministry.show', '2026-11');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertNotFound();

        $payroll = app(MonthlyPayrollPeriod::class);
        $month = $payroll->start('2026-11');
        $payroll->close($company, $month, $admin->id, $payroll->fingerprint($payroll->preview($company, $month)));
        $snapshot = $payroll->preview($company, $month);
        $this->get(route('admin.payroll.month.show', '2026-11'))->assertOk()->assertSee($url);
        $page = $this->get($url)->assertOk()->assertSee('Descargar Excel')->assertDontSee('Validar informe')->assertSee('0123456-1A');
        $report = app(MinistryPayrollReport::class)->report($company, '2026-11');
        $this->assertSame('3', $report['rows'][0]['cells']['branch']);
        $this->assertSame('8.00', $report['rows'][0]['cells']['paid_hours']);
        $this->assertSame('01/01/2025', $report['rows'][0]['cells']['hire_date']);
        $this->assertNotContains('Horas pagadas', $report['rows'][0]['pending']);
        $this->assertNotContains('Sucursal o ubicación adicional', $report['rows'][0]['pending']);
        $version = $page->viewData('revision');
        $download = fn (string $format, string $revision) => route('admin.payroll.ministry.download', ['2026-11', $format, 'version' => $revision]);
        $this->get($download('csv', $version))->assertNotFound();

        $excel = $this->get($download('xlsx', $version))->assertDownload('planilla-ministerio-2026-11.xlsx');
        $path = $excel->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[$sheet->getName()] = iterator_to_array($sheet->getRowIterator());
        }
        $reader->close();
        $sheet = 'FORMATO-MINISTERIO DE TRABAJO M';
        $this->assertSame([$sheet], array_keys($sheets));
        $rows = array_values($sheets[$sheet]);
        $this->assertCount(2, $rows);
        $this->assertCount(46, $rows[0]->toArray());
        $this->assertSame(array_values($report['columns']), $rows[0]->toArray());
        $this->assertSame('0123456-1A', $rows[1]->toArray()[2]);
        $this->assertSame(8, $rows[1]->toArray()[26]);
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($path));
        $this->assertFalse($archive->locateName('xl/sharedStrings.xml'));
        $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('ht="42"', $worksheet);
        $this->assertStringContainsString('width="11.21875"', $worksheet);
        $archive->close();
        unlink($path);
        $this->assertDatabaseCount('ministry_payroll_reports', 0);
        $this->assertSame($snapshot, $payroll->preview($company, $month));

        $payroll->reopen($company, $month, $admin->id, 'Actualizar cierre');
        $this->get($url)->assertNotFound();
        $payroll->close($company, $month, $admin->id, $payroll->fingerprint($payroll->preview($company, $month)));
        $this->get($url)->assertOk()->assertSee('Descargar Excel')->assertDontSee('Validar informe');
        $this->get($download('xlsx', $version))->assertConflict();
    }

    private function opening(User $admin): array
    {
        Storage::fake('local');
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        $period = DB::table('payroll_periods')->insertGetId([
            'company_id' => $company, 'year' => 2026, 'month' => 11,
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'OPEN',
        ]);
        $batch = app(PayrollImportService::class)->registerSource($company, $admin->id, 'original.xlsx', 'xlsx', 'original workbook');
        DB::table('import_batches')->where('id', $batch)->update(['status' => 'COMMITTED']);
        $run = DB::table('payroll_runs')->insertGetId([
            'period_id' => $period, 'run_version' => 1, 'status' => 'DRAFT', 'source_import_batch_id' => $batch,
            'calculation_config_json' => '{}', 'generated_by_user_id' => $admin->id, 'generated_at' => now(),
        ]);
        $employee = DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => '009', 'document_type' => 'CI', 'first_name' => 'Ana',
            'first_surname' => 'Demo', 'status' => 'ACTIVE', 'hire_date' => '2025-01-01',
        ]);
        DB::table('payroll_items')->insert([
            'run_id' => $run, 'employee_id' => $employee, 'salary_snapshot' => '3000.00',
            'historical_haber_basico' => '3000.00', 'snapshot_json' => '{}',
        ]);

        return [$company, $employee, $run];
    }

    private function freezeAt(string $time): void
    {
        $this->travelTo(Carbon::parse($time, MonthlyPayrollPeriod::ZONE));
    }

    private function commissionFile(string $name, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'commission-');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['cod empleado', 'Sucursal', 'nombre', 'LINEA', 'porcentaje de comision', 'sueldo total']));
        foreach ($rows as [$code, $amount]) {
            $writer->addRow(Row::fromValues([$code, 'Sucursal demo', 'Empleado demo', 'Línea demo', 1, $amount]));
        }
        $writer->close();
        try {
            return UploadedFile::fake()->createWithContent($name, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
