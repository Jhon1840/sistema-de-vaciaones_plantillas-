<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class PayrollCalculation
{
    public const CALCULATED_TOTALS = ['gross', 'absence_discount', 'deductions', 'net'];

    public const BASE_DAYS = 30;

    public const DEFAULT_AFP_PERCENT = '12.71';

    public const DEFAULT_AFP_TIERS = [
        ['threshold' => '13000', 'percent' => '1.15'],
        ['threshold' => '25000', 'percent' => '5.74'],
        ['threshold' => '35000', 'percent' => '11.48'],
    ];

    public const MONTHLY_FIELDS = [
        'paid_days' => 'Días pagados',
        'extra_hours' => 'Horas extra',
        'production_bonus' => 'Bono de producción',
        'other_bonuses' => 'Otros bonos',
        'sunday_days' => 'Días dominicales',
        'sunday_pay' => 'Importe de dominicales',
        'rc_iva' => 'Descuento RC-IVA',
        'tax_credit' => 'Saldo crédito fiscal',
        'other_deductions' => 'Otros descuentos adicionales',
        'advance' => 'Anticipo de sueldo',
    ];

    /**
     * @param  array<string, mixed>  $inputs
     * @param  list<array{threshold: string, percent: string}>  $tiers
     * @return array<string, string|int>
     */
    public function calculate(?string $salary, string $paidDays, array $inputs, string $seniorityBase, string $seniorityPercent, string $afpPercent, array $tiers, int $absenceDays, int $lateDays, int $monthWorkdays): array
    {
        $salary = BigDecimal::of($salary ?? '0');
        $basic = isset($inputs['basic']) ? BigDecimal::of($inputs['basic'])
            : $salary->multipliedBy($paidDays)->dividedBy(self::BASE_DAYS, 2, RoundingMode::HalfUp);
        $seniority = isset($inputs['seniority']) ? BigDecimal::of($inputs['seniority'])
            : $this->percent(BigDecimal::of($seniorityBase)->multipliedBy(3), $seniorityPercent)->toScale(2, RoundingMode::HalfUp);
        $extra = isset($inputs['extra_pay']) ? BigDecimal::of($inputs['extra_pay'])
            : $salary->multipliedBy($inputs['extra_hours'] ?? '0')->multipliedBy(2)
                ->dividedBy(BigDecimal::of($inputs['worked_days'] ?? self::BASE_DAYS)->multipliedBy(8), 2, RoundingMode::HalfUp);
        $gross = $basic->plus($seniority)->plus($extra)->plus($inputs['production_bonus'] ?? '0')
            ->plus($inputs['other_bonuses'] ?? '0')->plus($inputs['sunday_pay'] ?? '0');

        $afp = $this->percent($gross, $afpPercent);
        foreach ($tiers as $tier) {
            $excess = $gross->minus($tier['threshold']);
            if ($excess->isPositive()) {
                $afp = $afp->plus($this->percent($excess, $tier['percent']));
            }
        }
        $afp = isset($inputs['afp']) ? BigDecimal::of($inputs['afp']) : $afp->toScale(2, RoundingMode::HalfUp);
        $lateDiscountDays = intdiv($lateDays, 3);
        $attendance = $monthWorkdays > 0
            ? $gross->multipliedBy($absenceDays + $lateDiscountDays)->dividedBy($monthWorkdays, 2, RoundingMode::HalfUp)
            : BigDecimal::of('0.00');
        $absenceDiscount = $monthWorkdays > 0
            ? $gross->multipliedBy($absenceDays)->dividedBy($monthWorkdays, 2, RoundingMode::HalfUp)
            : BigDecimal::of('0.00');
        // Keep the rounded total for attendance when displaying its components separately.
        $other = isset($inputs['other']) ? BigDecimal::of($inputs['other'])
            : $attendance->minus($absenceDiscount)->plus($inputs['other_deductions'] ?? '0');
        $deductions = $afp->plus($inputs['rc_iva'] ?? '0')->plus($absenceDiscount)->plus($other)->plus($inputs['advance'] ?? '0');
        $net = (string) $gross->minus($deductions);

        return [
            'basic' => (string) $basic, 'seniority' => (string) $seniority, 'extra_pay' => (string) $extra,
            'gross' => (string) $gross, 'afp' => (string) $afp, 'absence_discount' => (string) $absenceDiscount, 'other' => (string) $other,
            'attendance_discount' => (string) $attendance, 'late_discount_days' => $lateDiscountDays,
            'deductions' => (string) $deductions, 'net' => $net,
        ];
    }

    private function percent(BigDecimal $amount, string $percent): BigDecimal
    {
        return $amount->multipliedBy($percent)->withPointMovedLeft(2);
    }
}
