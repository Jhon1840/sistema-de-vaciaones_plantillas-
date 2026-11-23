<?php

namespace Tests\Feature\Admin;

use App\Services\LeaveCalendarImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeaveCalendarImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplied_workbook_contains_both_sheets_and_all_five_branch_mappings(): void
    {
        $path = base_path('resources/excel/HORARIO Y FERIADOS POR SUCURSAL.xlsx');
        if (! is_file($path)) {
            $this->markTestSkipped('The untracked local calendar workbook is not mounted.');
        }
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);
        foreach (['SCZ' => 'Santa Cruz', 'LAPAZ' => 'La Paz', 'CBBA' => 'Cochabamba', 'SUCRE' => 'Sucre', 'TARIJA' => 'Tarija'] as $code => $name) {
            DB::table('branches')->insert(['company_id' => $company, 'code' => $code, 'name' => $name]);
        }
        $this->assertSame(70, app(LeaveCalendarImport::class)->import($path, $company));
        $this->assertDatabaseCount('work_schedules', 5);
        $this->assertDatabaseCount('work_schedule_days', 30);
        $this->assertDatabaseCount('non_working_days', 70);
        $this->assertDatabaseCount('leave_calendar_coverage', 5);

        $this->assertSame(70, app(LeaveCalendarImport::class)->import($path, $company));
        $this->assertDatabaseCount('non_working_days', 70);
        $this->assertDatabaseCount('work_schedule_days', 30);
    }
}
