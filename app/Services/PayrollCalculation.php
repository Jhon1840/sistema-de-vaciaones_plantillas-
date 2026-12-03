<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class PayrollCalculation
{
    public const CALCULATED_TOTALS = ['basic', 'seniority', 'gross', 'afp', 'deductions', 'net'];

    public const BASE_DAYS = 30;

    public const SENIORITY_MINIMUM_SALARY = '3300.00';

    public const DEFAULT_AFP_PERCENT = '12.71';

    // Fixed amounts used in the additional terms of the LATCO workbook's AE formulas.
    private const LATCO_AFP_REFERENCES = [
        '17' => '45026.64', // AE17
        '19' => '17986.49', // AE18
        '18' => '16867.58', // AE19
        '69' => '15000', // AE20
        '40' => '41141.72', // AE26
        '50' => '50741.36', // AE30
        '49' => '24174.85', // AE31
        '60' => '15298', // AE38
        '3' => '17313.31', // AE42
        '26' => '22882.61', // AE44
        '27' => '16705.59', // AE48
        '37' => '15220.38', // AE59
        '63' => '14454.14', // AE63
        '41' => '22618.53', // AE75
        '61' => '17233.02', // AE76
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
     * @return array<string, string|int>
     */
    public function calculate(?string $salary, string $paidDays, array $inputs, string $seniorityPercent, ?string $latcoEmployeeCode, int $absenceDays, int $lateDays, int $monthWorkdays): array
    {
        $salary = BigDecimal::of($salary ?? '0');
        $basic = $salary->multipliedBy($paidDays)->dividedBy(self::BASE_DAYS, 2, RoundingMode::HalfUp);
        $seniority = $this->percent(BigDecimal::of(self::SENIORITY_MINIMUM_SALARY)->multipliedBy(3), $seniorityPercent)
            ->toScale(2, RoundingMode::HalfUp);
        $extra = isset($inputs['extra_pay']) ? BigDecimal::of($inputs['extra_pay'])
            : $salary->multipliedBy($inputs['extra_hours'] ?? '0')->multipliedBy(2)
                ->dividedBy(BigDecimal::of($inputs['worked_days'] ?? self::BASE_DAYS)->multipliedBy(8), 2, RoundingMode::HalfUp);
        $gross = $basic->plus($seniority)->plus($extra)->plus($inputs['production_bonus'] ?? '0')
            ->plus($inputs['other_bonuses'] ?? '0')->plus($inputs['sunday_pay'] ?? '0');

        $afp = $this->afp($gross, $latcoEmployeeCode);
        $lateDiscountDays = intdiv($lateDays, 3);
        $lateDiscount = $monthWorkdays > 0
            ? $gross->multipliedBy($lateDiscountDays)->dividedBy($monthWorkdays, 2, RoundingMode::HalfUp)
            : BigDecimal::of('0.00');
        $absenceDiscount = isset($inputs['absence_discount'])
            ? BigDecimal::of($inputs['absence_discount'])->toScale(2)
            : $salary->multipliedBy($absenceDays)->dividedBy(self::BASE_DAYS, 2, RoundingMode::HalfUp);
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

    private function afp(BigDecimal $gross, ?string $latcoEmployeeCode): BigDecimal
    {
        // LATCO employee 56 uses the base-only formula from AE37.
        $rate = in_array($latcoEmployeeCode, ['17', '56'], true) ? '2.71' : self::DEFAULT_AFP_PERCENT;
        $amount = $this->percent($gross, $rate);
        $fixedReference = self::LATCO_AFP_REFERENCES[$latcoEmployeeCode ?? ''] ?? null;
        if ($fixedReference !== null) {
            $reference = BigDecimal::of($fixedReference);
            $amount = $amount->plus($this->percent($reference->minus(13000), '1.15'));
            if (in_array($latcoEmployeeCode, ['17', '40', '50'], true)) {
                $amount = $amount->plus($this->percent($reference->minus(25000), '5.74'))
                    ->plus($this->percent($reference->minus(35000), '11.48'));
            }
        }

        return $amount->toScale(2, RoundingMode::HalfUp);
    }

    private function percent(BigDecimal $amount, string $percent): BigDecimal
    {
        return $amount->multipliedBy($percent)->withPointMovedLeft(2);
    }
}
