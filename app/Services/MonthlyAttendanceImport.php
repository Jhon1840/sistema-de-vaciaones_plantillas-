<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MonthlyAttendanceImport
{
    public const ZONE = 'America/La_Paz';

    private const MAX_ROWS = 300_000;

    public function __construct(private AttendanceWorkbook $workbook, private AttendanceDay $day) {}

    public function import(string $path, int $companyId, int $actor, string $period, ?string $cutoff): void
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $period, self::ZONE)->startOfMonth();
        $maximum = min($start->endOfMonth()->toDateString(), now(self::ZONE)->subDay()->toDateString());
        $through = $cutoff ?? $maximum;
        if ($through < $start->toDateString() || $through > $maximum) {
            throw ValidationException::withMessages(['through' => 'El corte debe estar dentro del mes y ser anterior a hoy.']);
        }
        $from = $start->toDateString();

        DB::transaction(function () use ($path, $companyId, $actor, $from, $through): void {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            $branches = DB::table('branches')->where('company_id', $companyId)->get(['id', 'code', 'name', 'work_schedule_id'])->keyBy('id');
            $month = DB::table('attendance_months')->where(['company_id' => $companyId, 'month_start' => $from])->first();
            $days = DB::table('attendance_days')->where('attendance_month_id', $month?->id);
            if ($month !== null && (DB::table('payroll_item_attendance')->whereIn('attendance_day_id', (clone $days)->select('id'))->exists()
                || DB::table('attendance_incidents')->whereIn('attendance_day_id', (clone $days)->select('id'))->exists())) {
                throw ValidationException::withMessages(['file' => 'El mes ya tiene incidencias o datos de planilla asociados y no se puede reemplazar.']);
            }
            if (DB::table('attendance_days as d')->join('employees as e', 'e.id', '=', 'd.employee_id')
                ->where('e.company_id', $companyId)->whereNull('d.attendance_month_id')
                ->whereBetween('d.work_date', [$from, $through])->exists()) {
                throw ValidationException::withMessages(['file' => 'El período contiene registros de asistencia de otro origen.']);
            }

            $monthId = $month?->id ?? DB::table('attendance_months')->insertGetId([
                'company_id' => $companyId, 'month_start' => $from, 'through_date' => $through,
                'imported_by' => $actor, 'imported_at' => now(), 'source_rows' => 0, 'stored_events' => 0, 'identity_warnings' => 0,
            ]);
            if ($month !== null) {
                DB::table('attendance_events')->where('attendance_month_id', $monthId)->delete();
                $days->whereNull('edited_at')->delete();
            }

            [$rows, $events, $warnings] = $this->saveEvents($path, (int) $monthId, $companyId, $from, $through, $branches);
            $this->saveDays((int) $monthId, $companyId, $from, $through, $branches);
            DB::table('attendance_months')->where('id', $monthId)->update([
                'through_date' => $through, 'imported_by' => $actor, 'imported_at' => now(),
                'source_rows' => $rows, 'stored_events' => $events, 'identity_warnings' => $warnings,
            ]);
        });
    }

    /** @return array{int, int, int} */
    private function saveEvents(string $path, int $monthId, int $companyId, string $from, string $through, Collection $branches): array
    {
        $employees = DB::table('employees')->where('company_id', $companyId)->get(['id', 'employee_code', 'identity_document'])->keyBy('employee_code');
        $branchKeys = [];
        foreach ($branches as $branch) {
            foreach ([$branch->code, $branch->name] as $alias) {
                $branchKeys[AttendanceWorkbook::branchKey($alias)][$branch->id] = $branch->id;
            }
        }

        $count = $stored = 0;
        $warnings = $batch = [];
        foreach ($this->workbook->rows($path) as $event) {
            if (++$count > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'El archivo supera las 300.000 filas por mes.']);
            }
            $date = substr($event['at'], 0, 10);
            if (substr($date, 0, 7) !== substr($from, 0, 7)) {
                $this->invalidRow($event['row'], 'la marcación pertenece a otro mes.');
            }
            if ($date > $through) {
                continue;
            }
            $employee = $employees->get($event['code']);
            $matches = $branchKeys[$event['branch']] ?? [];
            if ($employee === null || count($matches) !== 1) {
                $this->invalidRow($event['row'], 'el ID_codEMP o la sucursal no identifica un registro único de la empresa.');
            }
            $branchId = reset($matches);
            $direction = $event['direction'];
            if ($event['document'] !== '' && $employee->identity_document !== '' && $event['document'] !== trim($employee->identity_document)) {
                $warnings[$employee->id] = true;
                $direction = 'review';
            }
            $batch[] = [
                'attendance_month_id' => $monthId, 'branch_id' => $branchId, 'employee_id' => $employee->id,
                'biometric_code_raw' => $event['code'], 'occurred_at' => $event['at'], 'direction' => $direction,
                'event_fingerprint' => hash('sha256', implode('|', ['month', $monthId, $employee->id, $branchId, $event['at'], $direction])),
            ];
            if (count($batch) === 1000) {
                $stored += DB::table('attendance_events')->insertOrIgnore($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $stored += DB::table('attendance_events')->insertOrIgnore($batch);
        }
        if ($stored === 0) {
            throw ValidationException::withMessages(['file' => 'No hay marcaciones para el período y la fecha de corte indicados.']);
        }

        return [$count, $stored, count($warnings)];
    }

    private function saveDays(int $monthId, int $companyId, string $from, string $through, Collection $branches): void
    {
        $schedules = DB::table('work_schedules')->where('company_id', $companyId)->where('active', true)
            ->whereIn('id', $branches->pluck('work_schedule_id')->filter())->pluck('late_tolerance_minutes', 'id');
        $weekdays = DB::table('work_schedule_days')->whereIn('schedule_id', $schedules->keys())->get()
            ->map(function (object $schedule) use ($schedules): object {
                $schedule->late_tolerance_minutes = (int) $schedules->get($schedule->schedule_id);

                return $schedule;
            })
            ->groupBy('schedule_id')->map(fn (Collection $days) => $days->keyBy('iso_weekday'));
        $holidays = DB::table('non_working_days')->where('company_id', $companyId)->where('affects_attendance', true)
            ->whereBetween('calendar_date', [$from, $through])->get(['calendar_date', 'branch_id'])
            ->groupBy('calendar_date')->map(fn (Collection $days) => $days->keyBy(fn ($day) => $day->branch_id ?? 0));
        $dates = CarbonImmutable::parse($from)->daysUntil(CarbonImmutable::parse($through));
        $processedAt = now()->toDateTimeString();

        DB::table('employees as e')->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->where('e.company_id', $companyId)->where('e.hire_date', '<=', $through)
            ->where(fn (Builder $query) => $query->whereNull('e.termination_date')->orWhere('e.termination_date', '>=', $from))
            ->where(fn (Builder $query) => $query->whereNotNull('e.termination_date')->orWhereNull('e.archived_at')->orWhere('e.archived_at', '>=', $from))
            ->select(['e.id', 'e.hire_date', 'e.termination_date', 'e.archived_at', 'p.branch_id'])
            ->chunkById(150, function (Collection $employees) use ($monthId, $branches, $weekdays, $schedules, $holidays, $dates, $processedAt, $from, $through): void {
                $ids = $employees->pluck('id');
                $events = DB::table('attendance_events')->where('attendance_month_id', $monthId)->whereIn('employee_id', $ids)
                    ->orderBy('occurred_at')->orderBy('id')->get(['employee_id', 'branch_id', 'occurred_at', 'direction'])->groupBy('employee_id');
                $assignments = DB::table('employee_assignments')->whereIn('employee_id', $ids)->where('valid_from', '<=', $through)
                    ->where(fn (Builder $query) => $query->whereNull('valid_to')->orWhere('valid_to', '>=', $from))
                    ->orderByDesc('valid_from')->orderByDesc('id')->get()->groupBy('employee_id');
                $approved = DB::table('leave_request_days as d')->join('leave_requests as r', 'r.id', '=', 'd.request_id')
                    ->whereIn('r.employee_id', $ids)->where('r.state', 'approved')->whereBetween('d.work_date', [$from, $through])
                    ->get(['r.employee_id', 'd.work_date', 'd.charge_days'])->groupBy('employee_id')
                    ->map(fn (Collection $entries) => $entries->groupBy('work_date')->map(fn (Collection $days) => $days->max('charge_days')));
                $batch = [];
                foreach ($employees as $employee) {
                    $employeeEvents = $events->get($employee->id, collect());
                    $eventBranches = $employeeEvents->pluck('branch_id')->unique();
                    $dailyEvents = $employeeEvents->groupBy(fn (object $event) => substr($event->occurred_at, 0, 10));
                    $employeeAssignments = $assignments->get($employee->id, collect());
                    $throughEmployment = $employee->termination_date ?? ($employee->archived_at ? substr($employee->archived_at, 0, 10) : $through);
                    foreach ($dates as $date) {
                        $key = $date->toDateString();
                        if ($key < $employee->hire_date || $key > $throughEmployment) {
                            continue;
                        }
                        $records = $dailyEvents->get($key, collect());
                        $locations = $records->pluck('branch_id')->unique();
                        $assignment = $employeeAssignments->first(fn (object $item) => $item->valid_from <= $key && ($item->valid_to === null || $item->valid_to >= $key));
                        $branchId = $locations->first() ?? $assignment->branch_id
                            ?? ($eventBranches->count() === 1 ? $eventBranches->first() : $employee->branch_id);
                        $branch = $branches->get($branchId);
                        $scheduleId = $branch->work_schedule_id ?? null;
                        $schedule = $weekdays->get($scheduleId)?->get($date->dayOfWeekIso);
                        $holiday = $holidays->get($key);
                        $leaveDays = (float) $approved->get($employee->id)?->get($key, 0);
                        $result = match (true) {
                            ($holiday?->has(0) ?? false) => ['status' => 'non_working'],
                            $locations->count() > 1 => ['status' => 'review', 'incomplete_punches' => true],
                            ($holiday?->has($branchId) ?? false) => ['status' => 'non_working'],
                            $weekdays->has($scheduleId) && ! ($schedule->is_working ?? false) => ['status' => 'non_working'],
                            $leaveDays >= 1 => ['status' => 'excused'],
                            $schedule === null || $schedule->morning_start === null || $schedule->morning_end === null
                                || (($schedule->afternoon_start === null) !== ($schedule->afternoon_end === null)) => ['status' => 'review', 'incomplete_punches' => true],
                            $leaveDays > 0 => ['status' => 'review', 'incomplete_punches' => true],
                            default => $this->day->calculate($schedule, $records),
                        };
                        $batch[] = [
                            'employee_id' => $employee->id, 'work_date' => $key, 'attendance_month_id' => $monthId,
                            'branch_id' => $locations->count() > 1 ? null : ($branch->id ?? null), 'processed_at' => $processedAt,
                            ...$result,
                        ] + [
                            'expected_start' => null, 'expected_end' => null, 'actual_first_in' => null,
                            'actual_last_out' => null, 'late_minutes' => 0, 'early_minutes' => 0, 'incomplete_punches' => false,
                        ];
                        if (count($batch) === 500) {
                            DB::table('attendance_days')->insertOrIgnore($batch);
                            $batch = [];
                        }
                    }
                }
                if ($batch !== []) {
                    DB::table('attendance_days')->insertOrIgnore($batch);
                }
            }, 'e.id', 'id');
    }

    private function invalidRow(int $row, string $message): never
    {
        throw ValidationException::withMessages(['file' => "Fila {$row}: {$message}"]);
    }
}
