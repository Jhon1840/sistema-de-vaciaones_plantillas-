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

    public const SPECIAL_AFP_COMPANY = 'LATCO';

    private const LATCO_REDUCED_AFP_CODES = ['17', '56'];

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
    public function calculate(?string $salary, string $paidDays, array $inputs, string $seniorityPercent, ?string $latcoEmployeeCode, int $absenceDays, int $lateDays, int $monthWorkdays, bool $approvedPrecision = false): array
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

        $afp = $this->afp($gross, $latcoEmployeeCode, $approvedPrecision);
        $lateDiscountDays = intdiv($lateDays, 3);
        $lateDiscount = $monthWorkdays > 0
            ? $gross->multipliedBy($lateDiscountDays)->dividedBy($monthWorkdays, $scale, RoundingMode::HalfUp)
            : BigDecimal::of('0.00');
        $absenceDiscount = isset($inputs['absence_discount'])
            ? BigDecimal::of($inputs['absence_discount'])->toScale($scale)
            : $salary->multipliedBy($absenceDays)->dividedBy(self::BASE_DAYS, $scale, RoundingMode::HalfUp);
        $other = isset($inputs['other']) ? BigDecimal::of($inputs['other'])
            : $lateDiscount->plus($inputs['other_deductions'] ?? '0');
        $deductions = $afp->plus($inputs['rc_iva'] ?? '0')->plus($absenceDiscount)->plus($other)->plus($inputs['advance'] ?? '0');
        $net = (string) $gross->minus($deductions);

        return [
            'basic' => (string) $basic, 'seniority' => (string) $seniority, 'extra_pay' => (string) $extra,
            'gross' => (string) $gross, 'afp' => (string) $afp, 'absence_discount' => (string) $absenceDiscount, 'other' => (string) $other,
            'attendance_discount' => (string) $absenceDiscount->plus($lateDiscount), 'late_discount_days' => $lateDiscountDays,
            'deductions' => (string) $deductions, 'net' => $net,
        ];
    }

    private function afp(BigDecimal $gross, ?string $latcoEmployeeCode, bool $approvedPrecision): BigDecimal
    {
        $amount = $this->percent($gross, $this->afpRate($latcoEmployeeCode));
        $tierBase = $approvedPrecision ? $gross->toScale(2, RoundingMode::HalfUp) : $gross;
        foreach (self::AFP_TIERS as $threshold => $rate) {
            $excess = $tierBase->minus($threshold);
            if ($excess->isPositive()) {
                $amount = $amount->plus($this->percent($excess, $rate));
            }
        }

        if ($approvedPrecision) {
            return $amount->toScale(max(2, $amount->strippedOfTrailingZeros()->getScale()));
        }

        return $amount->toScale(2, RoundingMode::HalfUp);
    }

    /** @return array<int|string, string> */
    public function specialAfpFormulas(): array
    {
        $formulas = [];
        foreach (self::LATCO_REDUCED_AFP_CODES as $code) {
            $formulas[$code] = $this->afpFormula($code);
        }

        return $formulas;
    }

    public function afpFormula(?string $latcoEmployeeCode = null): string
    {
        $terms = ['Total ganado × '.$this->afpRate($latcoEmployeeCode).' %'];
        foreach (self::AFP_TIERS as $threshold => $rate) {
            $terms[] = 'máx(Total ganado − Bs '.number_format($threshold, 0, ',', '.').', 0) × '.$rate.' %';
        }

        return implode(' + ', $terms);
    }

    private function afpRate(?string $latcoEmployeeCode): string
    {
        return in_array($latcoEmployeeCode, self::LATCO_REDUCED_AFP_CODES, true) ? '2.71' : self::DEFAULT_AFP_PERCENT;
    }

    private function percent(BigDecimal $amount, string $percent): BigDecimal
    {
        return $amount->multipliedBy($percent)->withPointMovedLeft(2);
    }
}
