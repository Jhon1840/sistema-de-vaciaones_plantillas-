<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class VacationAccrual
{
    public function run(int $companyId, bool $dryRun = false, ?callable $report = null): int
    {
        $today = CarbonImmutable::today('America/La_Paz');

        return DB::transaction(function () use ($companyId, $today, $dryRun, $report): int {
            // Serialize scheduled runs and manual retries for the same company.
            if (! DB::table('companies')->where('id', $companyId)->where('active', true)->lockForUpdate()->first()) {
                return 0;
            }
            $policy = DB::table('leave_policies')->where('company_id', $companyId)
                ->where('code', 'BO-ANNIVERSARY')->first();
            if ($policy && ! $policy->active) {
                return 0;
            }

            $policyId = $policy?->id;
            $employees = DB::table('employees as e')->where('e.company_id', $companyId)
                ->where('e.status', 'ACTIVE')->whereNull('e.archived_at')
                ->where('e.hire_date', '<=', $today->toDateString())
                ->where(fn ($q) => $q->whereNull('e.termination_date')->orWhere('e.termination_date', '>=', $today->toDateString()))
                ->select(['e.id', 'e.employee_code', 'e.seniority_date', 'e.hire_date'])
                ->selectSub(DB::table('vacation_ledger')->selectRaw('max(entry_date)')
                    ->whereColumn('employee_id', 'e.id')->where('entry_type', 'OPENING_BALANCE'), 'opening')
                ->selectSub(DB::table('vacation_grants')->selectRaw('max(anniversary_date)')
                    ->whereColumn('employee_id', 'e.id'), 'last_grant')
                ->get();

            $count = 0;
            foreach ($employees as $employee) {
                $start = CarbonImmutable::parse($employee->seniority_date ?? $employee->hire_date, 'America/La_Paz');
                $cutoff = max($employee->opening, $employee->last_grant, $start->toDateString());
                $first = max(1, (int) substr($cutoff, 0, 4) - $start->year);
                for ($years = $first; $years <= $today->year - $start->year; $years++) {
                    $date = $start->addYearsNoOverflow($years)->toDateString();
                    if ($date <= $cutoff || $date > $today->toDateString()) {
                        continue;
                    }

                    [$min, $max, $days] = match (true) {
                        $years <= 5 => [1, 5, 15],
                        $years <= 10 => [6, 10, 20],
                        default => [11, null, 30],
                    };
                    $count++;
                    if ($report !== null) {
                        $report("{$employee->employee_code} | {$date} | {$years} años | {$days} días");
                    }
                    if ($dryRun) {
                        continue;
                    }

                    $policyId ??= DB::table('leave_policies')->insertGetId([
                        'company_id' => $companyId, 'code' => 'BO-ANNIVERSARY',
                        'name' => 'Vacaciones por aniversario', 'feb29_rule' => 'FEBRUARY_28',
                    ]);
                    $tier = ['policy_id' => $policyId, 'min_completed_years' => $min,
                        'max_completed_years' => $max, 'annual_days' => $days];
                    $tierId = DB::table('vacation_entitlement_tiers')->where($tier)
                        ->whereNull('effective_to')->value('id')
                        ?? DB::table('vacation_entitlement_tiers')->insertGetId($tier + ['effective_from' => $date]);
                    $now = now('UTC');
                    $grantId = DB::table('vacation_grants')->insertGetId([
                        'employee_id' => $employee->id, 'policy_id' => $policyId,
                        'anniversary_date' => $date, 'completed_service_years' => $years,
                        'days_awarded' => $days, 'policy_tier_id' => $tierId, 'created_at' => $now,
                    ]);
                    DB::table('vacation_ledger')->insert([
                        'employee_id' => $employee->id, 'entry_date' => $date, 'recorded_at' => $now,
                        'entry_type' => 'ANNIVERSARY_GRANT', 'grant_id' => $grantId, 'delta_days' => $days,
                        'source_key' => "vacation-anniversary:{$employee->id}:{$years}",
                        'note' => 'Vacacion anual',
                    ]);
                }
            }

            return $count;
        });
    }
}
