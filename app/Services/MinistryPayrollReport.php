<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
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

    private const REVIEW = [
        'document_type', 'birth_date', 'first_surname', 'second_surname', 'names', 'nationality', 'sex',
        'hire_date', 'termination_date', 'position',
        'expedition', 'retired', 'contributes', 'disability', 'guardian', 'termination_reason',
        'health_fund', 'pension_provider', 'cua', 'branch', 'classification', 'contract_modality', 'contract_type',
        'paid_days', 'paid_hours', 'extra_hours', 'extra_pay', 'night_hours', 'night_pay',
        'sunday_extra_hours', 'sunday_extra_pay', 'sunday_workdays', 'sunday_work_pay', 'sunday_days', 'sunday_pay',
        'border_bonus', 'health', 'afp', 'other',
    ];

    private const REQUIRED = [
        'document_type', 'document', 'birth_date', 'names', 'nationality', 'sex', 'hire_date',
        'health_fund', 'pension_provider', 'cua', 'branch', 'position', 'contract_modality', 'contract_type',
        'paid_days', 'paid_hours', 'salary', 'seniority', 'rc_iva', 'health', 'afp',
    ];

    public function __construct(private MonthlyPayrollPeriod $payroll) {}

    public function closed(int $company, string $month): array
    {
        abort_unless(DB::table('companies')->where(['id' => $company, 'code' => self::COMPANY])->exists(), 404);
        $period = $this->payroll->preview($company, $this->payroll->start($month));
        abort_unless($period['status'] === 'closed' && $period['closed_run_id'] && $period['rows'], 404);

        return $period;
    }

    public function report(int $company, string $month): array
    {
        $period = $this->closed($company, $month);
        $run = (int) $period['closed_run_id'];
        $validation = DB::table('ministry_payroll_reports as report')
            ->leftJoin('users as actor', 'actor.id', '=', 'report.validated_by_user_id')
            ->where('report.run_id', $run)->first(['report.*', 'actor.name as validator_name']);

        if ($validation !== null) {
            $columns = $this->decode($validation->columns);
            $rows = $this->decode($validation->rows);
        } else {
            $columns = self::COLUMNS;
            unset($columns['employer_code']);
            $rows = $this->draft($company, $month, $period['rows']);
        }

        return [
            'run' => $run, 'columns' => $columns, 'rows' => $rows, 'validation' => $validation,
            'revision' => hash('sha256', json_encode([$run, $columns, $rows], JSON_THROW_ON_ERROR)),
        ];
    }

    public function reviewRows(array $report): iterable
    {
        yield ['Cierre', self::COLUMNS['document'], 'Versión', ...array_map(fn ($field) => self::COLUMNS[$field], self::REVIEW)];
        foreach ($report['rows'] as $row) {
            yield [$report['run'], $row['cells']['document'], $report['revision'], ...array_map(fn ($field) => $row['cells'][$field], self::REVIEW)];
        }
    }

    public function validate(int $company, string $month, int $actor, string $revision, string $template, string $review, array $references): void
    {
        $report = $this->report($company, $month);
        if ($revision !== $report['revision']) {
            $this->reject('review', 'El informe cambió. Abre la vista y descarga nuevamente la hoja de validación.');
        }
        $columns = $this->templateColumns($template);
        $rows = $this->validatedRows($review, $report);

        DB::transaction(function () use ($company, $month, $actor, $report, $columns, $rows, $references): void {
            DB::table('payroll_periods')->where([
                'company_id' => $company, 'year' => (int) substr($month, 0, 4), 'month' => (int) substr($month, 5, 2),
            ])->lockForUpdate()->first();
            if ($this->report($company, $month)['revision'] !== $report['revision']) {
                $this->reject('review', 'El informe cambió durante la validación. Vuelve a cargar la vista.');
            }
            DB::table('ministry_payroll_reports')->upsert([[
                'run_id' => $report['run'], 'validated_by_user_id' => $actor, 'validated_at' => now('UTC'),
                'columns' => json_encode($columns, JSON_THROW_ON_ERROR),
                'rows' => json_encode($rows, JSON_THROW_ON_ERROR),
                'references' => json_encode($references, JSON_THROW_ON_ERROR),
            ]], ['run_id'], ['validated_by_user_id', 'validated_at', 'columns', 'rows', 'references']);
        });
    }

    public function exportRows(array $report, bool $numeric): iterable
    {
        yield array_values($report['columns']);
        foreach ($report['rows'] as $row) {
            $values = [];
            foreach ($report['columns'] as $field => $label) {
                $value = $row['cells'][$field];
                if ($numeric && $value !== null && $this->isNumeric($field)) {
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
        $october = $this->october($month);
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
                'branch_in_payroll' => $source['branch'] ?? null,
            ];
        }

        return $rows;
    }

    private function october(string $month): array
    {
        $path = resource_path('excel/formatos.xlsx');
        if ($month !== '2026-11' || ! is_readable($path)) {
            return [];
        }
        $mapping = [
            4 => 'expedition', 11 => 'retired', 12 => 'contributes', 13 => 'disability', 14 => 'guardian',
            18 => 'health_fund', 19 => 'pension_provider', 20 => 'cua', 22 => 'classification',
            24 => 'contract_modality', 25 => 'contract_type',
        ];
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

    private function templateColumns(string $path): array
    {
        $header = $this->inputRows($path, 'template', true)[0] ?? [];
        $known = [];
        foreach (self::COLUMNS as $field => $label) {
            $known[$this->headerKey($label)] = $field;
        }
        foreach ([
            'Tipo de documento de identidad' => 'document_type', 'Número de documento de identidad' => 'document',
            'Lugar de expedición' => 'expedition', 'Sexo' => 'sex', 'Motivo de retiro' => 'termination_reason',
            'Tipo de contrato' => 'contract_type', 'Monto domingo trabajado' => 'sunday_work_pay',
            'Monto domingos trabajado' => 'sunday_work_pay', 'Bono de producción' => 'production_bonus',
            'Subsidio de frontera' => 'border_bonus', 'Aporte a caja de salud' => 'health', 'Aporte a la AFP' => 'afp',
        ] as $label => $field) {
            $known[$this->headerKey($label)] = $field;
        }
        $columns = [];
        foreach ($header as $label) {
            $field = $known[$this->headerKey($label ?? '')] ?? null;
            if ($field === null || isset($columns[$field]) || preg_match('/^[=+@-]|[\x00-\x1F]/u', $label)) {
                $this->reject('template', 'La plantilla OVT contiene una columna desconocida, duplicada o vacía.');
            }
            $columns[$field] = $label;
        }
        $required = self::COLUMNS;
        unset($required['employer_code']);
        if (array_diff_key($required, $columns) !== []) {
            $this->reject('template', 'La plantilla OVT debe contener las 46 columnas mensuales, con o sin Código de Empleador.');
        }

        return $columns;
    }

    private function validatedRows(string $path, array $report): array
    {
        $input = $this->inputRows($path, 'review');
        $expected = $this->reviewRows($report)->current();
        if (array_shift($input) !== $expected || count($input) !== count($report['rows'])) {
            $this->reject('review', 'Usa la hoja de validación de este informe y conserva sus encabezados y todas sus filas.');
        }
        $documents = [];
        foreach ($report['rows'] as $index => $row) {
            $document = $row['cells']['document'] ?? '';
            if ($document === '' || isset($documents[$document])) {
                $this->reject('review', 'El cierre contiene un documento vacío o duplicado.');
            }
            $documents[$document] = $index;
        }
        $rows = $report['rows'];
        foreach ($input as $index => $values) {
            $line = $index + 2;
            $document = $values[1] ?? '';
            if (($values[0] ?? null) !== (string) $report['run'] || ($values[2] ?? null) !== $report['revision']
                || ! isset($documents[$document]) || count($values) > count($expected)) {
                $this->reject('review', "La fila {$line} tiene un cierre, documento, versión o cantidad de columnas inválidos.");
            }
            $rowIndex = $documents[$document];
            unset($documents[$document]);
            $cells = $rows[$rowIndex]['cells'];
            foreach (self::REVIEW as $offset => $field) {
                $cells[$field] = $values[$offset + 3] ?? null;
            }
            $rows[$rowIndex]['cells'] = $this->validateCells($cells, $line);
            $rows[$rowIndex]['pending'] = [];
        }

        return $rows;
    }

    private function validateCells(array $cells, int $line): array
    {
        foreach ($cells as $field => $value) {
            $label = self::COLUMNS[$field];
            if ($value === null || $value === '') {
                if (in_array($field, self::REQUIRED, true) || ($field === 'termination_reason' && $cells['termination_date'])) {
                    $this->reject('review', "Fila {$line}: completa {$label}.");
                }

                continue;
            }
            if ($this->isNumeric($field)) {
                $rules = match ($field) {
                    'number' => ['integer', 'min:1'],
                    'paid_days' => ['integer', 'between:0,31'],
                    'sunday_workdays', 'sunday_days' => ['integer', 'between:0,5'],
                    'paid_hours' => ['numeric', 'decimal:0,2', 'between:0.01,24'],
                    default => ['numeric', 'decimal:0,2', 'between:0,999999999999.99'],
                };
            } else {
                $rules = match ($field) {
                    'birth_date', 'hire_date', 'termination_date' => ['date_format:d/m/Y'],
                    'sex' => ['in:M,F'],
                    'document_type' => ['in:CI,PASAPORTE'],
                    'document' => $cells['document_type'] === 'CI'
                        ? ['regex:/^\d+(?:-[A-Z0-9]{2})?$/D']
                        : ['regex:/^[A-Z0-9][A-Z0-9-]{0,39}$/iD'],
                    'cua' => ['regex:/^\d{1,30}$/D'],
                    'health_fund' => ['integer', 'between:1,9'],
                    'branch' => ['regex:/^\d+$/D'],
                    'contract_modality' => ['integer', 'between:1,5'],
                    'contract_type' => ['integer', 'between:1,2'],
                    'classification', 'termination_reason' => ['integer', 'between:1,10'],
                    default => ['string', 'max:255', 'not_regex:/^[=+@\\-]|[\\x00-\\x1F]/u'],
                };
            }
            if (validator(['value' => $value], ['value' => $rules])->fails()) {
                $this->reject('review', "Fila {$line}: valor inválido en {$label}.");
            }
        }

        return $cells;
    }

    private function inputRows(string $file, string $field, bool $headerOnly = false): array
    {
        $reader = new Reader;
        $rows = [];
        try {
            $reader->open($file);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $values = [];
                    foreach ($row->getCells() as $cell) {
                        if ($cell instanceof FormulaCell) {
                            $this->reject($field, 'El archivo debe contener valores sin fórmulas.');
                        }
                        $values[] = $this->text($cell->getValue());
                    }
                    while ($values !== [] && end($values) === null) {
                        array_pop($values);
                    }
                    if ($values !== []) {
                        $rows[] = $values;
                    }
                    if (count($rows) > 10000) {
                        $this->reject($field, 'El archivo excede el límite de filas.');
                    }
                    if ($headerOnly && $rows !== []) {
                        break;
                    }
                }
                break;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            $this->reject($field, 'No se pudo leer el archivo Excel.');
        } finally {
            $reader->close();
        }

        return $rows;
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

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
