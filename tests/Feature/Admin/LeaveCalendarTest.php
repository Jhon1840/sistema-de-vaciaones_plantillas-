<?php

namespace Tests\Feature\Admin;

use App\Services\LeaveCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LeaveCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function branch(): array
    {
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);
        $branch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'SCZ', 'name' => 'Santa Cruz']);

        return [$company, $branch];
    }

    public function test_calendar_displays_holidays_with_a_leave_type_filter_and_respects_branch(): void
    {
        [$company, $branch] = $this->branch();
        $otherBranch = DB::table('branches')->insertGetId(['company_id' => $company, 'code' => 'LPZ', 'name' => 'La Paz']);
        $type = DB::table('leave_request_types')->insertGetId([
            'company_id' => $company, 'code' => 'vacation', 'name' => 'Vacaciones',
            'charges_vacation' => true, 'requires_approval' => true,
        ]);
        $holiday = ['company_id' => $company, 'day_type' => 'LEAVE_CALENDAR_IMPORT'];
        DB::table('non_working_days')->insert([
            [...$holiday, 'branch_id' => $branch, 'calendar_date' => '2026-11-02', 'label' => 'Todos Santos'],
            [...$holiday, 'branch_id' => $otherBranch, 'calendar_date' => '2026-11-02', 'label' => 'Todos Santos'],
            [...$holiday, 'branch_id' => $otherBranch, 'calendar_date' => '2026-11-12', 'label' => 'Feriado local'],
            [...$holiday, 'branch_id' => null, 'calendar_date' => '2026-11-20', 'label' => 'Feriado general'],
            [...$holiday, 'branch_id' => null, 'calendar_date' => '2026-10-15', 'label' => 'Feriado de octubre'],
        ]);

        $url = route('admin.leave.calendar', ['month' => '2026-11', 'type' => $type]);
        $this->actingAs($this->administrativeUser())->get($url)->assertOk()
            ->assertViewHas('holidays', [
                '2026-11-02' => [['label' => 'Todos Santos', 'branches' => null]],
                '2026-11-12' => [['label' => 'Feriado local', 'branches' => 'La Paz']],
                '2026-11-20' => [['label' => 'Feriado general', 'branches' => null]],
            ])->assertSee('Todos Santos')->assertSee('Feriado local')->assertDontSee('Feriado de octubre');
        $this->get($url.'&branch='.$branch)->assertOk()
            ->assertSee('Todos Santos')->assertSee('Feriado general')->assertDontSee('Feriado local');
    }

    public function test_preview_excludes_sundays_and_holidays_but_counts_saturdays(): void
    {
        [$company, $branch] = $this->branch();
        DB::table('leave_calendar_coverage')->insert(['company_id' => $company, 'branch_id' => $branch, 'year' => 2026, 'source_checksum' => str_repeat('a', 64)]);
        DB::table('non_working_days')->insert(['company_id' => $company, 'branch_id' => $branch, 'calendar_date' => '2026-11-24', 'label' => 'Feriado', 'day_type' => 'holiday', 'affects_vacation' => true]);
        $result = app(LeaveCalendar::class)->preview($company, $branch, '2026-11-21', '2026-11-24', ['2026-11-23']);
        $this->assertSame('1.50', $result['total']);
        $this->assertSame('full', $result['days'][0]['portion']);
        $this->assertSame('excluded', $result['days'][1]['portion']);
        $this->assertSame('half', $result['days'][2]['portion']);
        $this->assertSame('holiday', $result['days'][3]['reason']);
        $this->assertSame([], $result['missing_years']);
    }

    public function test_half_day_on_saturday_is_rejected_and_uncovered_year_is_reported(): void
    {
        [$company, $branch] = $this->branch();
        $result = app(LeaveCalendar::class)->preview($company, $branch, '2027-01-01', '2027-01-01', []);
        $this->assertSame([2027], $result['missing_years']);

        $this->expectException(ValidationException::class);
        app(LeaveCalendar::class)->preview($company, $branch, '2026-11-21', '2026-11-21', ['2026-11-21']);
    }
}
