<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LeaveCalendar
{
    /** @return array{days: list<array{date: string, portion: string, charge: string, reason: ?string}>, total: string, missing_years: list<int>} */
    public function preview(int $companyId, int $branchId, string $start, string $end, array $halfDays): array
    {
        try {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $start);
            $through = CarbonImmutable::createFromFormat('!Y-m-d', $end);
            if (! $from || ! $through || $from->format('Y-m-d') !== $start || $through->format('Y-m-d') !== $end || $through->lt($from)) {
                $this->invalid('La fecha final debe ser igual o posterior a la fecha inicial.');
            }
        } catch (\Throwable) {
            $this->invalid('Ingrese fechas válidas para la solicitud.');
        }

        $halfDays = array_values(array_unique($halfDays));
        foreach ($halfDays as $date) {
            $parsed = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : false;
            if (! is_string($date) || ! $parsed || $parsed->format('Y-m-d') !== $date || $date < $start || $date > $end || $parsed->isWeekend()) {
                $this->invalid('Las fechas de media jornada deben ser días hábiles dentro del rango solicitado.');
            }
        }

        $years = range($from->year, $through->year);
        $covered = DB::table('leave_calendar_coverage')->where('company_id', $companyId)
            ->where(function ($query) use ($branchId): void {
                $query->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->whereIn('year', $years)->pluck('year')->map(fn ($year): int => (int) $year)->unique()->all();
        $missing = array_values(array_diff($years, $covered));
        $holidays = DB::table('non_working_days')->where('company_id', $companyId)->where('affects_vacation', true)
            ->where(function ($query) use ($branchId): void {
                $query->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->whereBetween('calendar_date', [$start, $end])->pluck('calendar_date')->all();
        $holidaySet = array_fill_keys($holidays, true);
        $halfSet = array_fill_keys($halfDays, true);
        foreach ($halfDays as $halfDate) {
            if (isset($holidaySet[$halfDate])) {
                $this->invalid('No se puede solicitar media jornada en un día feriado.');
            }
        }
        $days = [];
        $total = 0;
        for ($date = $from; $date->lte($through); $date = $date->addDay()) {
            $key = $date->toDateString();
            $reason = isset($holidaySet[$key]) ? 'holiday' : ($date->isSunday() ? 'sunday' : null);
            if ($reason !== null) {
                $portion = 'excluded';
                $charge = 0;
            } elseif (isset($halfSet[$key])) {
                $portion = 'half';
                $charge = 0.5;
            } else {
                $portion = 'full';
                $charge = 1;
            }
            $total += $charge;
            $days[] = ['date' => $key, 'portion' => $portion, 'charge' => number_format($charge, 2, '.', ''), 'reason' => $reason];
        }

        if ($total <= 0) {
            $this->invalid('El rango seleccionado no contiene días hábiles para descontar.');
        }

        return ['days' => $days, 'total' => number_format($total, 2, '.', ''), 'missing_years' => $missing];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['dates' => $message]);
    }
}
