<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PayrollAttendanceCalendar
{
    /**
     * @param  Collection<int, stdClass>  $employees
     * @return array<int, int>
     */
    public function workdays(int $companyId, CarbonImmutable $start, Collection $employees): array
    {
        $from = $start->toDateString();
        $through = $start->endOfMonth()->toDateString();
        $branches = DB::table('branches')->where('company_id', $companyId)->pluck('work_schedule_id', 'id');
        $weekdays = DB::table('work_schedule_days as d')->join('work_schedules as s', 's.id', '=', 'd.schedule_id')
            ->where('s.company_id', $companyId)->where('s.active', true)
            ->get(['d.schedule_id', 'd.iso_weekday', 'd.is_working'])->groupBy('schedule_id')
            ->map(fn (Collection $days): Collection => $days->pluck('is_working', 'iso_weekday'));
        $holidays = DB::table('non_working_days')->where('company_id', $companyId)->where('affects_attendance', true)
            ->whereBetween('calendar_date', [$from, $through])->get(['calendar_date', 'branch_id'])
            ->groupBy(fn (stdClass $holiday): int => (int) $holiday->branch_id)
            ->map(fn (Collection $days): Collection => $days->keyBy('calendar_date'));
        $assignments = DB::table('employee_assignments')->whereIn('employee_id', $employees->pluck('id'))
            ->where('valid_from', '<=', $through)
            ->where(fn ($query) => $query->whereNull('valid_to')->orWhere('valid_to', '>=', $from))
            ->orderByDesc('valid_from')->orderByDesc('id')
            ->get(['employee_id', 'branch_id', 'valid_from', 'valid_to'])->groupBy('employee_id');

        $workdaysByBranch = [];
        $dates = [];
        for ($date = $start; $date->toDateString() <= $through; $date = $date->addDay()) {
            $key = $date->toDateString();
            if ($date->isSunday() || isset($holidays[0][$key])) {
                continue;
            }
            $dates[] = $key;
            $workdaysByBranch[0][$key] = true;
            foreach ($branches as $branchId => $scheduleId) {
                $schedule = $weekdays->get($scheduleId);
                if (! isset($holidays[$branchId][$key]) && ($schedule === null || $schedule->get($date->dayOfWeekIso, false))) {
                    $workdaysByBranch[$branchId][$key] = true;
                }
            }
        }

        $totals = [];
        foreach ($employees as $employee) {
            $branch = $employee->branch_id ?? $employee->attendance_branch_id ?? 0;
            $employeeAssignments = $assignments->get($employee->id);
            if ($employeeAssignments === null) {
                $totals[$employee->id] = count($workdaysByBranch[$branch] ?? []);

                continue;
            }

            $totals[$employee->id] = 0;
            foreach ($dates as $date) {
                $assignment = $employeeAssignments->first(fn (stdClass $item): bool => $item->valid_from <= $date
                    && ($item->valid_to === null || $item->valid_to >= $date));
                $totals[$employee->id] += (int) isset($workdaysByBranch[$assignment->branch_id ?? $branch][$date]);
            }
        }

        return $totals;
    }
}
