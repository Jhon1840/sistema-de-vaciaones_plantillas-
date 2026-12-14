<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PensionRegime
{
    public function forMonth(array $employeeIds, CarbonImmutable $month): Collection
    {
        return DB::table('employee_pension_regimes')->whereIn('employee_id', $employeeIds)
            ->where('effective_month', '<=', $month->startOfMonth()->toDateString())
            ->selectRaw('distinct on (employee_id) *')->orderBy('employee_id')
            ->orderByDesc('effective_month')->get()->keyBy('employee_id');
    }

    public function resolve(?object $regime, ?string $birthDate, CarbonImmutable $month): array
    {
        $retired = (bool) ($regime->retired ?? false);
        $contributes = ! $retired || (bool) $regime->contributes;
        $risk = $birthDate === null || CarbonImmutable::parse($birthDate)->addYearsNoOverflow(65)->greaterThan($month->endOfMonth());
        $rates = [
            'cotizacion' => $contributes ? '10.00' : '0.00',
            'riesgo_comun' => $risk ? '1.71' : '0.00',
            'solidario' => '0.50',
            'comision' => '0.50',
        ];

        return [
            'retired' => $retired, 'contributes' => $contributes, 'rates' => $rates,
            'rate' => (string) BigDecimal::sum(...array_values($rates)),
            'effective_month' => $regime->effective_month ?? null,
            'pending' => ! $contributes && blank($regime->evidence),
        ];
    }
}
