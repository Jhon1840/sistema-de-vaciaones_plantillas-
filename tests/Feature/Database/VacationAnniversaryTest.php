<?php

namespace Tests\Feature\Database;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VacationAnniversaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_credits_each_anniversary_once_and_respects_opening_balances(): void
    {
        $company = DB::table('companies')->insertGetId(['code' => 'VAC', 'legal_name' => 'Vacaciones']);
        foreach (['FIRST' => '2026-12-01', 'FIFTH' => '2022-12-01', 'TENTH' => '2017-12-01'] as $code => $hireDate) {
            $employee = DB::table('employees')->insertGetId([
                'company_id' => $company, 'employee_code' => $code, 'document_type' => 'CI',
                'first_name' => $code, 'first_surname' => 'Prueba', 'hire_date' => $hireDate, 'status' => 'ACTIVE',
            ]);
            DB::table('vacation_ledger')->insert([
                'employee_id' => $employee, 'entry_type' => 'OPENING_BALANCE', 'entry_date' => '2027-11-30',
                'recorded_at' => now(), 'delta_days' => 5, 'source_key' => 'test-opening:'.$code,
            ]);
        }

        $this->travelTo(CarbonImmutable::parse('2027-11-30 23:59', 'America/La_Paz'));
        $this->artisan('vacations:grant-anniversaries')->assertSuccessful();
        $this->assertDatabaseCount('vacation_grants', 0);

        $this->travelTo(CarbonImmutable::parse('2027-12-01 00:15', 'America/La_Paz'));
        $this->artisan('vacations:grant-anniversaries', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('vacation_grants', 0);
        $this->artisan('vacations:grant-anniversaries')->assertSuccessful();
        $this->artisan('vacations:grant-anniversaries')->assertSuccessful();
        $this->assertDatabaseCount('vacation_grants', 3);
        foreach ([1 => 15, 5 => 20, 10 => 30] as $years => $days) {
            $this->assertDatabaseHas('vacation_grants', [
                'completed_service_years' => $years, 'anniversary_date' => '2027-12-01', 'days_awarded' => $days,
            ]);
        }
        $this->assertSame(65.0, (float) DB::table('vacation_ledger')->where('entry_type', 'ANNIVERSARY_GRANT')->sum('delta_days'));
    }
}
