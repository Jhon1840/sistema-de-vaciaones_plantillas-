<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;

final class PayrollCalculation
{
    public const CALCULATED_TOTALS = ['basic', 'seniority_percent', 'seniority', 'gross', 'afp', 'deductions', 'net'];

    public const BASE_DAYS = 30;

    public const SENIORITY_MINIMUM_SALARY = '3300.00';

    public const DEFAULT_AFP_PERCENT = '12.71';

    private const AFP_TIERS = [13000 => '1.15', 25000 => '5.74', 35000 => '11.48'];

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

    public function seniorityPercent(string $hireDate, DateTimeImmutable $periodEnd): string
    {
        $start = new DateTimeImmutable($hireDate, $periodEnd->getTimezone());
        $years = $start <= $periodEnd ? $start->diff($periodEnd)->y : 0;

        return match (true) {
            $years >= 25 => '50',
            $years >= 20 => '42',
            $years >= 15 => '34',
            $years >= 11 => '26',
            $years >= 8 => '18',
            $years >= 5 => '11',
            $years >= 2 => '5',
            default => '0',
        };
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array<string, string|int>
     */
    public function calculate(?string $salary, string $paidDays, array $inputs, string $seniorityPercent, ?string $pensionRate, int $absenceDays, int $lateDays, int $monthWorkdays, bool $approvedPrecision = false): array
    {
        $scale = $approvedPrecision ? 14 : 2;
        $salary = BigDecimal::of($salary ?? '0');
        $basic = $salary->multipliedBy($paidDays)->dividedBy(self::BASE_DAYS, $scale, RoundingMode::HalfUp);
        $seniority = $this->percent(BigDecimal::of(self::SENIORITY_MINIMUM_SALARY)->multipliedBy(3), $seniorityPercent)
            ->toScale(2, RoundingMode::HalfUp);
        $extra = isset($inputs['extra_pay']) ? BigDecimal::of($inputs['extra_pay'])
            : $salary->multipliedBy($inputs['extra_hours'] ?? '0')->multipliedBy(2)
                ->dividedBy(BigDecimal::of($inputs['worked_days'] ?? self::BASE_DAYS)->multipliedBy(8), $scale, RoundingMode::HalfUp);
        $gross = $basic->plus($seniority)->plus($extra)->plus($inputs['production_bonus'] ?? '0')
            ->plus($inputs['other_bonuses'] ?? '0')->plus($inputs['sunday_pay'] ?? '0');

        $pension = $this->pensionAmounts($gross, $pensionRate ?? self::DEFAULT_AFP_PERCENT);
        $afp = $pension['total'];
        $lateDiscountDays = intdiv($lateDays, 3);
        $lateDiscount = $monthWorkdays > 0
            ? $gross->multipliedBy($lateDiscountDays)->dividedBy($monthWorkdays, $scale, RoundingMode::HalfUp)
            : BigDecimal::of('0.00');
        $absenceDiscount = isset($inputs['absence_discount'])
            ? BigDecimal::of($inputs['absence_discount'])->toScale($scale)
            : $salary->multipliedBy($absenceDays)->dividedBy(self::BASE_DAYS, $scale, RoundingMode::HalfUp);
        $other = isset($inputs['other']) ? BigDecimal::of($inputs['other'])
            : $lateDiscount->plus($inputs['other_deductions'] ?? '0');
        $money = fn (BigDecimal|string $value): BigDecimal => BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
        $gross = BigDecimal::sum($money($basic), $money($seniority), $money($extra),
            $money($inputs['production_bonus'] ?? '0'), $money($inputs['other_bonuses'] ?? '0'), $money($inputs['sunday_pay'] ?? '0'));
        $deductions = BigDecimal::sum($afp, $money($inputs['rc_iva'] ?? '0'), $money($absenceDiscount), $money($other), $money($inputs['advance'] ?? '0'));
        $net = (string) $gross->minus($deductions);

        return [
            'basic' => (string) $basic, 'seniority' => (string) $seniority, 'extra_pay' => (string) $extra,
            'gross' => (string) $gross, 'afp' => (string) $afp, 'absence_discount' => (string) $absenceDiscount, 'other' => (string) $other,
            'attendance_discount' => (string) $absenceDiscount->plus($lateDiscount), 'late_discount_days' => $lateDiscountDays,
            'deductions' => (string) $deductions, 'net' => $net,
            'pension_ordinary' => (string) $pension['ordinary'], 'pension_ans' => (string) $pension['ans'],
        ];
    }

    public function pensionAmounts(BigDecimal $gross, string $rate): array
    {
        $ordinary = $this->percent($gross, $rate);
        $ans = BigDecimal::zero();
        foreach (self::AFP_TIERS as $threshold => $rate) {
            $excess = $gross->minus($threshold);
            if ($excess->isPositive()) {
                $ans = $ans->plus($this->percent($excess, $rate));
            }
        }

        return ['ordinary' => $ordinary, 'ans' => $ans, 'total' => $ordinary->plus($ans)->toScale(2, RoundingMode::HalfUp)];
    }

    public function afpFormula(string $rate = self::DEFAULT_AFP_PERCENT): string
    {
        $terms = ['Total ganado × '.$rate.' %'];
        foreach (self::AFP_TIERS as $threshold => $rate) {
            $terms[] = 'máx(Total ganado − Bs '.number_format($threshold, 0, ',', '.').', 0) × '.$rate.' %';
        }

        return implode(' + ', $terms);
    }

    private function percent(BigDecimal $amount, string $percent): BigDecimal
    {
        return $amount->multipliedBy($percent)->withPointMovedLeft(2);
    }
}
