<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

final class MinistryPayrollReport
{
    public const COMPANY = 'LATCO';

    private const COLUMNS = [
        'number' => 'Nro.', 'employer_code' => 'Codigo de Empleador',
        'document_type' => 'Tipo documento identidad', 'document' => 'Número documento de identidad',
        'expedition' => 'Expedicion', 'birth_date' => 'Fecha de nacimiento',
        'first_surname' => 'Apellido Paterno', 'second_surname' => 'Apellido Materno', 'names' => 'Nombres',
        'nationality' => 'País de nacionalidad', 'sex' => 'Sexo (M/F)', 'retired' => 'Jubilado',
        'contributes' => '¿Aporta a la AFP?', 'disability' => '¿Persona con discapacidad?',
        'guardian' => 'Tutor de persona con discapacidad', 'hire_date' => 'Fecha de ingreso',
        'termination_date' => 'Fecha de retiro', 'termination_reason' => 'Motivo retiro',
        'health_fund' => 'Caja de salud', 'pension_provider' => 'AFP a la que aporta', 'cua' => 'NUA/CUA',
        'branch' => 'Sucursal o ubicación adicional', 'classification' => 'Clasificación laboral', 'position' => 'Cargo',
        'contract_modality' => 'Modalidad de contrato', 'contract_type' => 'Tipo contrato',
        'paid_days' => 'Días pagados', 'paid_hours' => 'Horas pagadas', 'salary' => 'Haber Básico',
        'seniority' => 'Bono de antigüedad', 'extra_hours' => 'Horas extra', 'extra_pay' => 'Monto horas extra',
        'night_hours' => 'Horas recargo nocturno', 'night_pay' => 'Monto horas extra nocturnas',
        'sunday_extra_hours' => 'Horas extra dominicales', 'sunday_extra_pay' => 'Monto horas extra dominicales',
        'sunday_workdays' => 'Domingos trabajados', 'sunday_work_pay' => 'Monto domingo trabajado',
        'sunday_days' => 'Nro. dominicales', 'sunday_pay' => 'Salario dominical',
        'production_bonus' => 'Bono producción', 'border_bonus' => 'Subsidio frontera',
        'other_bonuses' => 'Otros bonos y pagos', 'rc_iva' => 'RC-IVA', 'health' => 'Aporte Caja Salud',
        'afp' => 'Aporte AFP', 'other' => 'Otros descuentos',
    ];

    private const DATES = ['birth_date', 'hire_date', 'termination_date'];

    private const AMOUNTS = [
        'salary', 'seniority', 'extra_pay', 'night_pay', 'sunday_extra_pay', 'sunday_work_pay',
        'sunday_pay', 'production_bonus', 'border_bonus', 'other_bonuses', 'rc_iva', 'health', 'afp', 'other',
    ];

    private const QUANTITIES = [
        'number', 'paid_days', 'paid_hours', 'extra_hours', 'night_hours', 'sunday_extra_hours',
        'sunday_workdays', 'sunday_days',
    ];

    private const WHOLE_NUMBERS = ['number', 'paid_days', 'sunday_days', 'sunday_workdays'];

    private const REQUIRED = [
        'document_type', 'document', 'birth_date', 'names', 'nationality', 'sex', 'hire_date',
        'health_fund', 'pension_provider', 'cua', 'branch', 'position', 'contract_modality', 'contract_type',
        'paid_days', 'paid_hours', 'salary', 'seniority', 'rc_iva', 'health', 'afp',
    ];

    public function __construct(private MonthlyPayrollPeriod $payroll, private PayrollSlip $slips) {}

    public function closed(int $company, string $month): array
    {
        abort_unless(DB::table('companies')->where(['id' => $company, 'code' => self::COMPANY])->exists(), 404);
        $start = $this->payroll->start($month);
        $period = $this->payroll->preview($company, $start);
        abort_unless($period['status'] === 'closed', 404);

        if ($period['closed_run_id'] === null) {
            $run = DB::table('payroll_runs as runs')
                ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
                ->where('periods.company_id', $company)
                ->where('periods.year', $start->year)
                ->where('periods.month', $start->month)
                ->where('runs.status', 'CLOSED')
                ->whereNotNull('runs.source_import_batch_id')
                ->orderByDesc('runs.run_version')
                ->value('runs.id');
            if ($run !== null) {
                $period['closed_run_id'] = $run;
                $period['rows'] = $this->slips->rows((int) $run, originalPrecision: true);
            }
        }
        abort_unless($period['rows'], 404);

        return $period;
    }

    public function report(int $company, string $month): array
    {
        $period = $this->closed($company, $month);
        $run = (int) $period['closed_run_id'];
        $savedReport = DB::table('ministry_payroll_reports')->where('run_id', $run)->first(['columns', 'rows']);

        if ($savedReport !== null) {
            $columns = $this->decode($savedReport->columns);
            $rows = $this->decode($savedReport->rows);
        } else {
            $columns = self::COLUMNS;
            if ($month !== '2026-10') {
                unset($columns['employer_code']);
            }
            $rows = $this->draft($company, $month, $period['rows']);
        }

        $pensions = array_filter(array_column($rows, 'pension'));
        $summary = $pensions === [] ? null : [
            'afp' => (string) BigDecimal::sum(...array_map(fn (array $row): string => $row['cells']['afp'] ?? '0', $rows)),
            'reduced' => count(array_filter($pensions, fn (array $row): bool => BigDecimal::of($row['rate'])->isLessThan('12.71'))),
            'ans' => count(array_filter($pensions, fn (array $row): bool => BigDecimal::of($row['ans'])->isPositive())),
            'net_difference' => (string) BigDecimal::sum(...array_map(fn (array $row): string => $row['net_difference'] ?? '0', $pensions)),
        ];

        return [
            'columns' => $columns, 'rows' => $rows, 'savedReport' => $savedReport !== null,
            'pensionSummary' => $summary,
            'revision' => hash('sha256', json_encode([$run, $columns, $rows], JSON_THROW_ON_ERROR)),
        ];
    }

    public function exportRows(array $report): iterable
    {
        $columns = self::COLUMNS;
        unset($columns['employer_code']);
        yield array_values($columns);
        foreach ($report['rows'] as $row) {
            $values = [];
            foreach (array_keys($columns) as $field) {
                $value = $row['cells'][$field];
                if ($value !== null && $this->isNumeric($field)) {
                    $value = (float) $value;
                }
                $values[] = $value;
            }
            yield $values;
        }
    }

    private function draft(int $company, string $month, array $snapshots): array
    {
        $people = DB::table('employees')->where('company_id', $company)->whereIn('id', array_column($snapshots, 'employee_id'))
            ->get()->keyBy('id');
        $branchCodes = DB::table('branches')->where('company_id', $company)->whereNotNull('ministry_ovt_code')
            ->pluck('ministry_ovt_code', 'name');
        $paidHours = DB::table('payroll_periods')->where([
            'company_id' => $company, 'year' => (int) substr($month, 0, 4), 'month' => (int) substr($month, 5, 2),
        ])->value('ministry_paid_hours');
        $october = $this->october($month);
        $period = $this->payroll->start($month);
        $pensions = app(PensionRegime::class);
        $regimes = $month === '2026-10' ? $pensions->forMonth(array_column($snapshots, 'employee_id'), $period) : collect();
        $calculation = app(PayrollCalculation::class);
        $documentCounts = [];
        foreach ($snapshots as $snapshot) {
            $person = $people->get($snapshot['employee_id']);
            $base = $this->identityCardBase($snapshot['cells']['document'] ?? '', $person);
            if ($base !== null) {
                $documentCounts[$base] = ($documentCounts[$base] ?? 0) + 1;
            }
        }
        $rows = [];
        foreach ($snapshots as $index => $snapshot) {
            $source = $snapshot['cells'];
            $person = $people->get($snapshot['employee_id']);
            $base = $this->identityCardBase($source['document'] ?? '', $person);
            $document = $this->document($source['document'] ?? '', $person);
            $metadata = $base !== null && $documentCounts[$base] === 1 ? ($october[$base] ?? []) : [];
            $regime = $regimes->get($snapshot['employee_id']);
            $pension = $snapshot['pension'] ?? ($regime === null ? null : $pensions->resolve($regime, $source['birth_date'] ?? null, $period));
            $cells = array_fill_keys(array_keys(self::COLUMNS), null);
            foreach (['birth_date', 'nationality', 'sex', 'hire_date', 'position', 'paid_days', 'salary', 'seniority',
                'extra_hours', 'extra_pay', 'sunday_days', 'sunday_pay', 'production_bonus', 'other_bonuses', 'rc_iva', 'afp'] as $field) {
                $cells[$field] = $source[$field] ?? null;
            }
            $cells = array_replace($cells, $metadata, [
                'number' => (string) ($index + 1), 'employer_code' => $source['code'] ?? null,
                'document_type' => $person?->document_type, 'document' => $document,
                'names' => trim(($person?->first_name ?? '').' '.($person?->middle_name ?? '')) ?: null,
                'first_surname' => $person?->first_surname, 'second_surname' => $person?->second_surname,
                'termination_date' => str_contains($source['change'] ?? '', 'R') ? ($source['change_date'] ?? null) : null,
                'branch' => $branchCodes->get($source['branch'] ?? ''),
                'paid_hours' => $paidHours ?? ($metadata['paid_hours'] ?? null),
                'health' => (string) BigDecimal::of($source['gross'] ?? '0')->multipliedBy('0.10'),
                'other' => (string) BigDecimal::of($source['other'] ?? '0')->plus($source['advance'] ?? '0'),
            ]);
            foreach (self::DATES as $field) {
                $date = $cells[$field];
                if (is_string($date) && preg_match('/^(\\d{4})-(\\d{2})-(\\d{2})$/D', $date, $parts)) {
                    $cells[$field] = "$parts[3]/$parts[2]/$parts[1]";
                }
            }
            foreach ([...self::AMOUNTS, ...self::QUANTITIES] as $field) {
                if (is_numeric($cells[$field])) {
                    $original = BigDecimal::of($cells[$field]);
                    $whole = in_array($field, self::WHOLE_NUMBERS, true);
                    $rounded = $original->toScale($whole ? 0 : 2, RoundingMode::HalfUp);
                    $cells[$field] = $whole && ! $original->isEqualTo($rounded) ? null : (string) $rounded;
                }
            }
            $pending = ['Aportes y descuentos por conciliar'];
            $reconciliation = null;
            if ($pension !== null) {
                $cells['retired'] = $pension['retired'] ? '1' : '0';
                $cells['contributes'] = $pension['contributes'] ? '1' : '0';
                if ($pension['pending']) {
                    $pending[] = 'Suspensión pendiente de respaldo';
                }
                if (is_numeric($source['gross'] ?? null) && is_numeric($cells['afp'])) {
                    $money = fn (mixed $value): BigDecimal => BigDecimal::of($value ?? '0')->toScale(2, RoundingMode::HalfUp);
                    $amounts = $calculation->pensionAmounts(BigDecimal::of($source['gross']), $pension['rate']);
                    $reconciliation = [
                        'rate' => $pension['rate'],
                        'ordinary' => $pension['ordinary'] ?? (string) $amounts['ordinary'],
                        'ans' => $pension['ans'] ?? (string) $amounts['ans'],
                        'difference' => $month === '2026-10' ? (string) $money($cells['afp'])->minus($amounts['total']) : null,
                        'net_difference' => isset($source['net'], $source['deductions'])
                            ? (string) $money($source['gross'])->minus($money($source['deductions']))->minus($money($source['net']))
                            : null,
                    ];
                    if (! $money($reconciliation['difference'])->isZero()) {
                        $pending[] = 'Diferencia entre AFP registrada y calculada';
                    }
                    if (! $money($reconciliation['net_difference'])->isZero()) {
                        $pending[] = 'Diferencia de redondeo en líquido pagable';
                    }
                }
            }
            foreach (self::REQUIRED as $field) {
                if ($cells[$field] === null || $cells[$field] === '') {
                    $pending[] = self::COLUMNS[$field];
                }
            }
            if ($metadata === []) {
                $pending[] = 'Datos auxiliares sin cruce único';
            }
            if (! empty($source['change'])) {
                $pending[] = 'Novedad laboral por confirmar';
            }
            $rows[] = [
                'cells' => $cells, 'pending' => $pending, 'advance' => $source['advance'] ?? null,
                'absence' => $source['absence_discount'] ?? null, 'other_in_payroll' => $source['other'] ?? null,
                'branch_in_payroll' => $source['branch'] ?? null, 'pension' => $reconciliation,
            ];
        }

        return $rows;
    }

    private function october(string $month): array
    {
        $path = resource_path('excel/formatos.xlsx');
        if (! in_array($month, ['2026-10', '2026-11'], true) || ! is_readable($path)) {
            return [];
        }
        $mapping = [
            4 => 'expedition', 11 => 'retired', 12 => 'contributes', 13 => 'disability', 14 => 'guardian',
            18 => 'health_fund', 19 => 'pension_provider', 20 => 'cua', 22 => 'classification',
            24 => 'contract_modality', 25 => 'contract_type',
        ];
        if ($month === '2026-10') {
            $mapping[27] = 'paid_hours';
        }
        $reader = new Reader;
        $reader->open($path);
        $matches = [];
        $duplicates = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() !== 'MINISTERIO DE TRABAJO-MENSUAL') {
                    continue;
                }
                foreach ($sheet->getRowIterator() as $index => $row) {
                    $values = $row->toArray();
                    if ($index === 1) {
                        $labels = array_values(self::COLUMNS);
                        foreach ([2, 3, ...array_keys($mapping)] as $position) {
                            if ($this->headerKey((string) ($values[$position] ?? '')) !== $this->headerKey($labels[$position])) {
                                return [];
                            }
                        }

                        continue;
                    }
                    $key = $this->baseDocument((string) ($values[3] ?? ''));
                    if (strtoupper(trim((string) ($values[2] ?? ''))) !== 'CI' || $key === null) {
                        continue;
                    }
                    if (isset($matches[$key])) {
                        $duplicates[$key] = true;
                    }
                    foreach ($mapping as $position => $field) {
                        $matches[$key][$field] = $this->text($values[$position] ?? null);
                    }
                }
                break;
            }
        } finally {
            $reader->close();
        }

        return array_diff_key($matches, $duplicates);
    }

    private function baseDocument(string $value): ?string
    {
        return preg_match('/^\\s*(\\d+)/', $value, $parts) ? $parts[1] : null;
    }

    private function identityCardBase(string $snapshot, ?object $person): ?string
    {
        return strtoupper($person?->document_type ?? '') === 'CI' ? $this->baseDocument($snapshot) : null;
    }

    private function document(string $snapshot, ?object $person): ?string
    {
        if (strtoupper($person?->document_type ?? '') !== 'CI') {
            return $this->text($snapshot);
        }
        $base = $this->baseDocument($snapshot);
        if ($base === null) {
            return null;
        }
        if (preg_match('/^\\s*\\d+\\s*(-[A-Z0-9]{2})(?:\\s|$)/i', $snapshot, $parts)) {
            return $base.strtoupper($parts[1]);
        }
        if ($base === (string) $person->identity_document && preg_match('/^-?([A-Z0-9]{2})$/i', $person->identity_complement ?? '', $parts)) {
            return $base.'-'.strtoupper($parts[1]);
        }

        return $base;
    }

    private function text(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y');
        }
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }

    private function headerKey(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($value)));
    }

    private function isNumeric(string $field): bool
    {
        return in_array($field, self::AMOUNTS, true) || in_array($field, self::QUANTITIES, true);
    }

    private function decode(string $json): array
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
