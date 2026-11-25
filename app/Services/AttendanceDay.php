<?php

namespace App\Services;

final class AttendanceDay
{
    /** @param iterable<object> $events */
    public function calculate(object $schedule, iterable $events): array
    {
        $start = $schedule->morning_start;
        $morningEnd = $schedule->morning_end;
        $secondStart = $schedule->afternoon_start;
        $secondEnd = $schedule->afternoon_end;
        $firstIn = $firstOut = $secondIn = $secondOut = null;
        $hasEvents = false;
        foreach ($events as $event) {
            $hasEvents = true;
            $time = substr($event->occurred_at, 11, 8);
            if ($event->direction === 'in') {
                if ($time < $morningEnd) {
                    $firstIn ??= $event->occurred_at;
                } elseif ($secondStart !== null && $time < $secondEnd) {
                    $secondIn ??= $event->occurred_at;
                }
            } elseif ($event->direction === 'out' && $time >= $start) {
                if ($secondStart === null || $time <= $secondStart) {
                    $firstOut = $event->occurred_at;
                } else {
                    $secondOut = $event->occurred_at;
                }
            }
        }
        $incomplete = $hasEvents && (
            $firstIn === null || $firstOut === null || $firstOut <= $firstIn
            || ($secondStart !== null && ($secondIn === null || $secondOut === null || $secondOut <= $secondIn))
        );
        $tolerance = $schedule->morning_tolerance_minutes ?? $schedule->late_tolerance_minutes;
        $secondTolerance = $schedule->afternoon_tolerance_minutes ?? $schedule->late_tolerance_minutes;

        return [
            'expected_start' => $start,
            'expected_end' => $secondEnd ?? $morningEnd,
            'actual_first_in' => $firstIn ?? $secondIn,
            'actual_last_out' => $secondOut ?? $firstOut,
            'late_minutes' => $this->late($firstIn, $start, $tolerance) + $this->late($secondIn, $secondStart, $secondTolerance),
            'early_minutes' => $this->early($firstIn, $firstOut, $morningEnd) + $this->early($secondIn, $secondOut, $secondEnd),
            'incomplete_punches' => $incomplete,
            'status' => $hasEvents ? ($incomplete ? 'review' : 'present') : 'absent',
        ];
    }

    private function late(?string $actual, ?string $expected, int $tolerance): int
    {
        if ($actual === null || $expected === null) {
            return 0;
        }
        $minutes = intdiv($this->seconds(substr($actual, 11)) - $this->seconds($expected), 60);

        return $minutes > $tolerance ? $minutes : 0;
    }

    private function early(?string $entry, ?string $exit, ?string $expected): int
    {
        if ($entry === null || $exit === null || $exit <= $entry || $expected === null) {
            return 0;
        }

        return max(0, intdiv($this->seconds($expected) - $this->seconds(substr($exit, 11)), 60));
    }

    private function seconds(string $time): int
    {
        return (int) substr($time, 0, 2) * 3600 + (int) substr($time, 3, 2) * 60 + (int) substr($time, 6, 2);
    }
}
