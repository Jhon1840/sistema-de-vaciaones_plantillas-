<?php

namespace App\Console\Commands;

use App\Services\VacationAccrual;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use stdClass;

final class GrantAnniversaryVacations extends Command
{
    private const START = '2026-11-01';

    private const ZONE = 'America/La_Paz';

    protected $signature = 'vacations:grant-anniversaries
        {--dry-run : Muestra los créditos pendientes sin guardarlos}
        {--other-companies : Excluye la empresa operativa procesada cada hora}';

    protected $description = 'Acredita las vacaciones ganadas por aniversario laboral';

    public function handle(VacationAccrual $accrual): int
    {
        $today = CarbonImmutable::today(self::ZONE);
        $dryRun = (bool) $this->option('dry-run');
        $count = 0;
        $operating = config('workforce.company_code');
        // LATCO retains its corrected tiers even if the operating company changes.
        $codes = [$operating, 'LATCO'];
        $companies = DB::table('companies')->where('active', true)->whereIn('code', $codes);
        if ($this->option('other-companies')) {
            $companies->where('code', '<>', $operating);
        }
        foreach ($companies->pluck('id') as $id) {
            $count += $accrual->run($id, $dryRun, fn (string $credit) => $this->line($credit));
        }

        DB::table('employees as e')->join('companies as c', 'c.id', '=', 'e.company_id')
            ->whereNotIn('c.code', $codes)
            ->where('c.active', true)->where('e.status', 'ACTIVE')->whereNull('e.archived_at')
            ->whereNotNull('e.hire_date')->where('e.hire_date', '<=', $today->toDateString())
            ->select('e.id', 'e.company_id')->chunkById(200, function ($employees) use ($today, $dryRun, &$count): void {
                foreach ($employees as $employee) {
                    $credits = DB::transaction(fn (): array => $this->grant($employee, $today, $dryRun), 3);
                    $count += count($credits);
                    foreach ($credits as $credit) {
                        $this->line($credit);
                    }
                }
            }, 'e.id', 'id');

        $this->info($count.' créditos de vacaciones '.($dryRun ? 'pendientes' : 'registrados').'.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function grant(stdClass $candidate, CarbonImmutable $today, bool $dryRun): array
    {
        $company = DB::table('companies')->where('id', $candidate->company_id)->where('active', true)->lockForUpdate()->first();
        $employee = DB::table('employees')->where('id', $candidate->id)->where('company_id', $candidate->company_id)
            ->where('status', 'ACTIVE')->whereNull('archived_at')->whereNotNull('hire_date')->lockForUpdate()->first();
        if ($company === null || $employee === null) {
            return [];
        }

        $hired = CarbonImmutable::parse($employee->hire_date, self::ZONE);
        $through = $employee->termination_date === null ? $today->toDateString() : min($today->toDateString(), $employee->termination_date);
        $opening = DB::table('vacation_ledger')->where('employee_id', $employee->id)->where('entry_type', 'OPENING_BALANCE')->max('entry_date');
        $credits = [];
        $firstYear = max(1, ((int) substr(max(self::START, $opening ?? self::START), 0, 4)) - $hired->year);

        for ($years = $firstYear; ; $years++) {
            $date = $hired->addYearsNoOverflow($years)->toDateString();
            if ($date > $through) {
                break;
            }

            $source = "vacation-anniversary:{$employee->id}:{$years}";
            if ($date < self::START || ($opening !== null && $date <= $opening)
                || DB::table('vacation_grants')->where('employee_id', $employee->id)
                    ->where(fn ($query) => $query->where('anniversary_date', $date)->orWhere('completed_service_years', $years))->exists()
                || DB::table('vacation_ledger')->where('source_key', $source)->exists()) {
                continue;
            }

            $minimumYears = match (true) {
                $years >= 10 => 10,
                $years >= 5 => 5,
                default => 1,
            };
            $days = [1 => 15, 5 => 20, 10 => 30][$minimumYears];
            if (! $dryRun) {
                $this->record($employee, $date, $years, $minimumYears, $days, $source);
            }
            $credits[] = "{$employee->employee_code} | {$date} | {$years} años | {$days} días";
        }

        return $credits;
    }

    private function record(stdClass $employee, string $date, int $years, int $minimumYears, int $days, string $source): void
    {
        $policyKey = ['company_id' => $employee->company_id, 'code' => 'BO-ANNIVERSARY'];
        $policy = DB::table('leave_policies')->where($policyKey)->value('id')
            ?? DB::table('leave_policies')->insertGetId($policyKey + [
                'name' => 'Vacaciones por aniversario de Bolivia', 'feb29_rule' => 'FEBRUARY_28',
            ]);
        $tierKey = ['policy_id' => $policy, 'min_completed_years' => $minimumYears, 'effective_from' => self::START];
        $tier = DB::table('vacation_entitlement_tiers')->where($tierKey)->value('id')
            ?? DB::table('vacation_entitlement_tiers')->insertGetId($tierKey + [
                'max_completed_years' => [1 => 4, 5 => 9, 10 => null][$minimumYears], 'annual_days' => $days,
            ]);
        $recordedAt = now('UTC');
        $grant = DB::table('vacation_grants')->insertGetId([
            'employee_id' => $employee->id, 'policy_id' => $policy, 'policy_tier_id' => $tier,
            'anniversary_date' => $date, 'completed_service_years' => $years, 'days_awarded' => $days, 'created_at' => $recordedAt,
        ]);
        DB::table('vacation_ledger')->insert([
            'employee_id' => $employee->id, 'entry_date' => $date, 'recorded_at' => $recordedAt,
            'entry_type' => 'ANNIVERSARY_GRANT', 'delta_days' => $days, 'grant_id' => $grant,
            'source_key' => $source, 'note' => "Vacaciones por {$years} años de servicio.",
        ]);
    }
}
