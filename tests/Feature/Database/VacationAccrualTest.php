<?php

namespace Tests\Feature\Database;

use App\Services\VacationMovements;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VacationAccrualTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_commands_share_the_corrected_policy_without_duplicate_credits(): void
    {
        $this->employee();
        $this->travelTo(CarbonImmutable::parse('2026-12-01', 'America/La_Paz'));
        $this->artisan('vacations:grant-anniversaries --other-companies')->assertSuccessful();
        $this->artisan('vacations:grant-anniversaries --dry-run')
            ->expectsOutput('A1 | 2026-12-01 | 5 años | 15 días')->assertSuccessful();
        $this->assertDatabaseCount('vacation_grants', 0);
        $this->assertDatabaseCount('vacation_ledger', 0);
        $this->artisan('vacations:grant-anniversaries')->assertSuccessful();
        $this->accrue('2026-12-01', 0);
        $this->accrue('2027-12-01', 1);
        $this->artisan('vacations:grant-anniversaries')->assertSuccessful();
        $this->assertDatabaseCount('vacation_grants', 6);
        $this->assertEquals(95, DB::table('vacation_ledger')->sum('delta_days'));
    }

    public function test_increases_start_on_the_sixth_and_eleventh_anniversaries(): void
    {
        $employee = $this->employee();
        $this->accrue('2022-11-30', 0);
        $this->accrue('2026-12-01', 5);
        $ledger = DB::table('vacation_ledger')->where('employee_id', $employee);
        $this->assertEquals(75, $ledger->sum('delta_days'));
        $this->accrue('2026-12-01', 0);
        $this->accrue('2027-12-01', 1);
        $this->assertEquals(95, $ledger->sum('delta_days'));
        $this->accrue('2031-12-01', 4);
        $this->assertEquals(175, $ledger->sum('delta_days'));
        $this->accrue('2032-12-01', 1);
        $this->assertEquals(205, $ledger->sum('delta_days'));
        $this->assertDatabaseCount('vacation_grants', 11);
    }

    public function test_opening_balance_includes_the_cutoff_and_charges_are_preserved(): void
    {
        $employee = $this->employee();
        foreach (['OPENING_BALANCE' => 3, 'leave_approved' => -1.5] as $type => $days) {
            DB::table('vacation_ledger')->insert([
                'employee_id' => $employee, 'entry_type' => $type, 'delta_days' => $days,
                'entry_date' => '2025-12-01', 'recorded_at' => now(), 'source_key' => $type,
            ]);
        }
        $this->accrue('2026-11-30', 0);
        $this->accrue('2026-12-01', 1);
        $this->assertEquals(16.5, DB::table('vacation_ledger')->where('employee_id', $employee)->sum('delta_days'));
        DB::table('employees')->where('id', $employee)->update(['termination_date' => '2027-11-30']);
        $this->accrue('2027-12-01', 0);
    }

    public function test_archived_employees_are_excluded_and_leap_day_is_preserved(): void
    {
        $employee = DB::table('employees')->where('id', $this->employee());
        $employee->update(['seniority_date' => '2024-02-29', 'archived_at' => '2025-01-01']);
        $this->accrue('2025-02-28', 0);
        $employee->update(['archived_at' => null]);
        $this->accrue('2025-02-28', 1);
        $this->accrue('2028-02-28', 2);
        $this->accrue('2028-02-29', 1);
    }

    public function test_legacy_grants_are_corrected_once_and_original_entries_remain(): void
    {
        $employee = $this->employee();
        $company = DB::table('employees')->where('id', $employee)->value('company_id');
        $policy = DB::table('leave_policies')->insertGetId([
            'company_id' => $company, 'code' => 'BO-ANNIVERSARY', 'name' => 'Vacaciones',
        ]);
        foreach ([5 => 20, 10 => 30] as $years => $days) {
            $date = (2021 + $years).'-12-01';
            $tier = DB::table('vacation_entitlement_tiers')->insertGetId([
                'policy_id' => $policy, 'min_completed_years' => $years,
                'max_completed_years' => $years === 5 ? 9 : null,
                'annual_days' => $days, 'effective_from' => '2026-11-01',
            ]);
            $grant = DB::table('vacation_grants')->insertGetId([
                'policy_id' => $policy, 'policy_tier_id' => $tier, 'employee_id' => $employee,
                'completed_service_years' => $years, 'days_awarded' => $days, 'anniversary_date' => $date,
            ]);
            DB::table('vacation_ledger')->insert([
                'employee_id' => $employee, 'entry_type' => 'ANNIVERSARY_GRANT', 'delta_days' => $days,
                'entry_date' => $date, 'recorded_at' => now(), 'grant_id' => $grant,
                'source_key' => "vacation-anniversary:{$employee}:{$years}",
            ]);
        }

        $migration = require database_path('migrations/2026_12_22_000001_correct_vacation_anniversaries.php');
        $migration->up();
        $migration->up();
        $this->accrue('2031-12-01', 0);
        $this->assertDatabaseCount('vacation_ledger', 4);
        $this->assertEquals(50, DB::table('vacation_ledger')->where('entry_type', 'ANNIVERSARY_GRANT')->sum('delta_days'));
        $this->assertEquals(35, DB::table('vacation_ledger')->sum('delta_days'));
        $rows = VacationMovements::query()->orderBy('l.entry_date')->get();
        $this->assertSame(['Vacacion anual', 'Vacacion anual'], $rows->pluck('entry_type')->all());
        $this->assertSame(['15.00', '20.00'], $rows->pluck('delta_days')->all());
        $this->assertSame([null, null], $rows->pluck('note')->all());
        $this->assertDatabaseHas('vacation_grants', ['completed_service_years' => 5, 'days_awarded' => 15]);
        $this->assertDatabaseHas('vacation_grants', ['completed_service_years' => 10, 'days_awarded' => 20]);
    }

    private function employee(): int
    {
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'LATCO']);

        return DB::table('employees')->insertGetId([
            'company_id' => $company, 'employee_code' => 'A1', 'document_type' => 'CI',
            'identity_document' => '123', 'first_name' => 'Ana', 'first_surname' => 'Paz',
            'hire_date' => '2021-12-01', 'seniority_date' => '2021-12-01', 'status' => 'ACTIVE',
        ]);
    }

    private function accrue(string $date, int $expected): void
    {
        $this->travelTo(CarbonImmutable::parse($date, 'America/La_Paz'));
        $this->artisan('vacations:accrue')->expectsOutput("Aniversarios acreditados: {$expected}")->assertSuccessful();
    }
}
