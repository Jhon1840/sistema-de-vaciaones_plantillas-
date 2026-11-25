<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

final class LeaveCalendarImport
{
    private const BRANCHES = [
        'SANT CRUZ' => 'Santa Cruz', 'SANTA CRUZ' => 'Santa Cruz', 'LA PAZ' => 'La Paz',
        'COCHABAMBA' => 'Cochabamba', 'SUCRE' => 'Sucre', 'TARIJA' => 'Tarija',
    ];

    private const BRANCH_CODES = ['Santa Cruz' => 'SCZ', 'La Paz' => 'LAPAZ', 'Cochabamba' => 'CBBA', 'Sucre' => 'SUCRE', 'Tarija' => 'TARIJA'];

    /** Import and completely validate the workbook before writing any calendar data. */
    public function import(string $path, int $companyId): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->fail('The workbook path must point to a readable XLSX file.');
        }
        $reader = new Reader;
        $opened = false;
        try {
            $reader->open($path);
            $opened = true;
            $schedules = [];
            $holidays = [];
            $foundSchedule = false;
            $foundHoliday = false;
            foreach ($reader->getSheetIterator() as $sheet) {
                $name = mb_strtoupper(trim($sheet->getName()));
                if ($name === 'HORARIOS') {
                    $foundSchedule = true;
                    $branch = null;
                    $header = false;
                    foreach ($sheet->getRowIterator() as $rowNo => $row) {
                        $cells = $row->toArray();
                        if (mb_strtoupper(trim((string) ($cells[1] ?? ''))) === 'SUCURSAL') {
                            $header = true;

                            continue;
                        }
                        if (! $header) {
                            continue;
                        }
                        $branchValue = trim((string) ($cells[1] ?? ''));
                        if ($branchValue !== '') {
                            $branch = $this->branch($branchValue, (int) $rowNo);
                        }
                        $day = $this->weekday((string) ($cells[2] ?? ''));
                        if ($day === null) {
                            continue;
                        }
                        if ($branch === null) {
                            $this->fail("Schedule row {$rowNo} has no branch.");
                        }
                        // Entrada2 is the return from lunch. A continuous shift leaves both second times blank.
                        $times = ['start' => $this->time($cells[3] ?? null, (int) $rowNo), 'end' => $this->time($cells[4] ?? null, (int) $rowNo), 'start2' => $this->time($cells[5] ?? null, (int) $rowNo), 'end2' => $this->time($cells[6] ?? null, (int) $rowNo)];
                        $times['tolerance'] = $this->tolerance($cells[7] ?? null, (int) $rowNo);
                        $times['tolerance2'] = $this->tolerance($cells[8] ?? null, (int) $rowNo);
                        if ($times['start'] === null || $times['end'] === null || $times['start'] >= $times['end'] || (($times['start2'] === null) !== ($times['end2'] === null)) || ($times['start2'] !== null && ($times['start2'] >= $times['end2'] || $times['end'] > $times['start2']))) {
                            $this->fail("Invalid schedule times on row {$rowNo}.");
                        }
                        if (isset($schedules[$branch][$day])) {
                            $this->fail("Duplicate weekday on schedule row {$rowNo}.");
                        }
                        $schedules[$branch][$day] = $times;
                    }
                    if (! $header) {
                        $this->fail('The Horarios sheet is missing its SUCURSAL header.');
                    }
                } elseif ($name === 'DIANOLABORAL') {
                    $foundHoliday = true;
                    $branch = null;
                    $header = false;
                    foreach ($sheet->getRowIterator() as $rowNo => $row) {
                        $cells = $row->toArray();
                        if (mb_strtoupper(trim((string) ($cells[1] ?? ''))) === 'OFICINA') {
                            $header = true;

                            continue;
                        }
                        if (! $header) {
                            continue;
                        }
                        $branchValue = trim((string) ($cells[1] ?? ''));
                        if ($branchValue !== '') {
                            $branch = $this->branch($branchValue, (int) $rowNo);
                        }
                        $detail = trim((string) ($cells[2] ?? ''));
                        $date = $this->date($cells[3] ?? null);
                        if ($detail === '' && $date === null && $branchValue === '') {
                            continue;
                        }
                        if ($branch === null || $detail === '' || $date === null) {
                            $this->fail("Holiday row {$rowNo} is incomplete or invalid.");
                        }
                        $holidays[$branch][$date] = $detail;
                    }
                    if (! $header) {
                        $this->fail('The DiaNoLaboral sheet is missing its OFICINA header.');
                    }
                }
            }
            if (! $foundSchedule || ! $foundHoliday) {
                $this->fail('The workbook must contain both Horarios and DiaNoLaboral sheets.');
            }
            if (count($schedules) !== 5 || count($holidays) !== 5) {
                $this->fail('Both sheets must contain all five branch mappings.');
            }
            foreach ($schedules as $branch => $days) {
                if (count($days) !== 6 || ! isset($days[6])) {
                    $this->fail("Branch {$branch} must define five weekdays and Saturday.");
                }
            }
            $checksum = hash_file('sha256', $path);

            return DB::transaction(function () use ($companyId, $schedules, $holidays, $checksum): int {
                DB::table('companies')->where('id', $companyId)->lockForUpdate()->first() ?: $this->fail('The operating company is unavailable.');
                $branchIds = [];
                foreach (self::BRANCH_CODES as $canonical => $branchCode) {
                    $id = DB::table('branches')->where('company_id', $companyId)->where('code', $branchCode)->value('id');
                    if ($id !== null) {
                        $branchIds[$canonical] = (int) $id;
                    }
                }
                foreach (array_keys($schedules) as $branch) {
                    if (! isset($branchIds[$branch])) {
                        $this->fail("Branch {$branch} is not configured for the operating company.");
                    }
                }
                foreach ($branchIds as $branch => $branchId) {
                    $code = 'LEAVE-'.strtoupper(substr(hash('sha256', $branch), 0, 20));
                    $scheduleId = DB::table('work_schedules')->where('company_id', $companyId)->where('code', $code)->value('id');
                    if ($scheduleId === null) {
                        $scheduleId = DB::table('work_schedules')->insertGetId(['company_id' => $companyId, 'code' => $code, 'name' => "Leave calendar {$branch}", 'active' => true]);
                    }
                    foreach ($schedules[$branch] as $weekday => $time) {
                        DB::table('work_schedule_days')->updateOrInsert(['schedule_id' => $scheduleId, 'iso_weekday' => $weekday], [
                            'is_working' => true,
                            'morning_start' => $time['start'],
                            'morning_end' => $time['end'],
                            'afternoon_start' => $time['start2'],
                            'afternoon_end' => $time['end2'],
                            'morning_tolerance_minutes' => $time['tolerance'],
                            'afternoon_tolerance_minutes' => $time['tolerance2'],
                        ]);
                    }
                    DB::table('branches')->where('id', $branchId)->where('company_id', $companyId)->update(['work_schedule_id' => $scheduleId]);
                }
                foreach ($holidays as $branch => $items) {
                    foreach ($items as $date => $detail) {
                        DB::table('non_working_days')->updateOrInsert(['company_id' => $companyId, 'branch_id' => $branchIds[$branch], 'calendar_date' => $date, 'day_type' => 'LEAVE_CALENDAR_IMPORT'], ['label' => $detail, 'affects_vacation' => true, 'affects_attendance' => true]);
                    }
                }
                foreach ($holidays as $branch => $items) {
                    foreach (array_unique(array_map(fn ($date): int => (int) substr($date, 0, 4), array_keys($items))) as $year) {
                        DB::table('leave_calendar_coverage')->updateOrInsert(['company_id' => $companyId, 'branch_id' => $branchIds[$branch], 'year' => $year], ['source_checksum' => $checksum, 'updated_at' => now(), 'created_at' => now()]);
                    }
                }

                return array_sum(array_map('count', $holidays));
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->fail('Unable to import the workbook; no calendar data was applied.');
        } finally {
            if ($opened) {
                $reader->close();
            }
        }
    }

    private function branch(string $value, int $row): string
    {
        $key = mb_strtoupper(trim($value));
        if (! isset(self::BRANCHES[$key])) {
            $this->fail("Unknown branch on row {$row}.");
        }

        return self::BRANCHES[$key];
    }

    private function weekday(string $value): ?int
    {
        $names = ['LUNES' => 1, 'MARTES' => 2, 'MIERCOLES' => 3, 'MIÉRCOLES' => 3, 'JUEVES' => 4, 'VIERNES' => 5, 'SABADO' => 6, 'SÁBADO' => 6, 'DOMINGO' => 7];
        $key = mb_strtoupper(trim($value));
        if ($key === '') {
            return null;
        }
        if (! isset($names[$key])) {
            $this->fail('The schedule contains an unrecognized weekday.');
        }

        return $names[$key];
    }

    private function time(mixed $value, int $row): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s');
        }
        if (is_int($value) || is_float($value)) {
            return gmdate('H:i:s', (int) round(((float) $value - floor((float) $value)) * 86400));
        }
        if (is_string($value)) {
            $date = DateTimeImmutable::createFromFormat('!H:i', trim($value)) ?: DateTimeImmutable::createFromFormat('!H:i:s', trim($value));
            if ($date) {
                return $date->format('H:i:s');
            }
        }
        $this->fail("Invalid time on schedule row {$row}.");
    }

    private function tolerance(mixed $value, int $row): ?int
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (! preg_match('/^(\d{1,2})(?:\s*min)?$/iD', $text, $matches)) {
            $this->fail("Invalid attendance tolerance on schedule row {$row}.");
        }

        return (int) $matches[1];
    }

    private function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_int($value) || is_float($value)) {
            return DateTimeImmutable::createFromFormat('!Y-m-d', '1899-12-30')->modify('+'.(int) $value.' days')->format('Y-m-d');
        }
        if (! is_string($value)) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, trim($value));
            if ($date && $date->format($format) === trim($value)) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
