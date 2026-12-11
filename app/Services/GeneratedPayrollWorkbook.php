<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class GeneratedPayrollWorkbook
{
    public const ADVANCE_OPTIONS = ['NA' => 'NA', 'QUINCENAL' => 'Quincena'];

    public const COLUMNS = [
        'number' => 'Nº', 'code' => 'CODIGO DE EMPLEADO', 'advance_flag' => 'ANTICIPO', 'branch' => 'SUCURSAL',
        'document' => 'C.I.', 'tax_code' => 'CODIGO RC-IVA', 'tax_credit' => 'SALDO CREDITO FISCAL', 'yes_no' => 'S/N',
        'name' => 'APELLIDOS Y NOMBRES', 'nationality' => 'NAC.', 'birth_date' => 'FECHA DE NACIM.', 'sex' => 'SEXO',
        'position' => 'OCUPACION QUE DESEMPEÑA', 'worked_days' => 'DIAS TRAB', 'hire_date' => 'FECHA INGRESO',
        'change' => 'NOV. R/I', 'change_date' => 'FECHA DE NOVEDAD REAL', 'salary' => 'HABER BASICO', 'paid_days' => 'DIAS PAG',
        'basic' => 'SUELDO BASICO', 'seniority_percent' => '%', 'seniority' => 'BONO ANT (B)', 'extra_hours' => 'HRS. EXT.',
        'extra_pay' => 'IMP. H. EXTRA', 'production_bonus' => 'BONO DE PROD', 'other_bonuses' => 'OTROS BONOS',
        'sunday_days' => 'No DE DIAS', 'sunday_pay' => 'DOMINICALES', 'gross' => 'TOTAL GANADO', 'afp' => 'APORTE AFP',
        'rc_iva' => '13%    RC-IVA', 'absence_discount' => 'DESCUENTO POR FALTAS', 'other' => 'OTROS DCTOS', 'advance' => 'ANTICIPO SUELDO',
        'deductions' => 'TOTAL DESCT', 'net' => 'LIQUIDO PAGABLE', 'notes' => 'OBS.',
    ];

    private const SUM_COLUMNS = [
        'tax_credit', 'worked_days', 'salary', 'paid_days', 'basic', 'seniority', 'extra_hours', 'extra_pay',
        'production_bonus', 'other_bonuses', 'sunday_days', 'sunday_pay', 'gross', 'afp', 'rc_iva', 'absence_discount', 'other',
        'advance', 'deductions', 'net',
    ];

    public static function isEditable(string $field): bool
    {
        return isset(self::COLUMNS[$field]) && ! in_array($field, PayrollCalculation::CALCULATED_TOTALS, true);
    }

    public static function advanceOption(?string $value): ?string
    {
        return match (mb_strtoupper(trim($value ?? ''))) {
            'QUINCENAL', 'QUINCENO', 'QUINCENA' => 'QUINCENAL',
            'NA' => 'NA',
            default => null,
        };
    }

    public static function cellInputType(string $field): string
    {
        return match (true) {
            in_array($field, ['birth_date', 'hire_date', 'change_date'], true) => 'date',
            in_array($field, self::SUM_COLUMNS, true), $field === 'number', $field === 'seniority_percent' => 'number',
            default => 'text',
        };
    }

    /** @return list<string> */
    public static function cellRules(string $field, bool $approvedPrecision = false): array
    {
        return match ($field) {
            'number' => ['integer', 'between:1,2147483647'],
            'salary' => ['numeric', $approvedPrecision ? 'decimal:0,4' : 'decimal:0,2', 'between:0,999999999999.99'],
            'worked_days' => ['numeric', 'decimal:0,2', 'between:1,31'],
            'paid_days', 'sunday_days' => ['numeric', 'decimal:0,2', 'between:0,30'],
            'extra_hours' => ['numeric', 'decimal:0,2', 'between:0,744'],
            'other', 'other_bonuses' => ['numeric', 'decimal:0,2', 'between:-999999999999.99,999999999999.99'],
            'advance_flag' => ['string', 'in:'.implode(',', array_keys(self::ADVANCE_OPTIONS))],
            'notes' => ['string', 'max:500'],
            default => match (self::cellInputType($field)) {
                'date' => ['date_format:Y-m-d'],
                'number' => ['numeric', 'decimal:0,2', 'between:0,999999999999.99'],
                default => ['string', 'max:255'],
            },
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, string>
     */
    public function totals(array $rows): array
    {
        $totals = array_fill_keys(self::SUM_COLUMNS, BigDecimal::of('0.00'));
        foreach ($rows as $row) {
            foreach ($totals as $column => $total) {
                $totals[$column] = $total->plus($row['cells'][$column] ?? '0');
            }
        }

        return ['name' => 'TOTALES'] + array_map(fn (BigDecimal $total): string => (string) $total, $totals);
    }

    /** @param list<array<string, mixed>> $rows */
    public function download(string $period, array $rows): BinaryFileResponse
    {
        $sheetRows = (function () use ($rows): iterable {
            yield Row::fromValues(array_values(self::COLUMNS));
            foreach ($rows as $row) {
                yield $this->row($row['cells']);
            }
            yield $this->row($this->totals($rows));
        })();

        return $this->downloadSheet('Planilla '.$period, "planilla-{$period}.xlsx", $sheetRows);
    }

    /**
     * @param  iterable<Row>  $rows
     * @param  array<string, iterable<Row>>  $additionalSheets
     */
    public function downloadSheet(string $sheet, string $filename, iterable $rows, array $additionalSheets = []): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'planilla-');
        if ($path === false) {
            throw new RuntimeException('No se pudo crear el archivo Excel.');
        }
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName($sheet);
            foreach ($rows as $row) {
                $writer->addRow($row);
            }
            foreach ($additionalSheets as $name => $sheetRows) {
                $writer->addNewSheetAndMakeItCurrent()->setName($name);
                foreach ($sheetRows as $row) {
                    $writer->addRow($row);
                }
            }
            $writer->close();
        } catch (Throwable $exception) {
            @unlink($path);
            throw $exception;
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    /** @param array<string, mixed> $cells */
    private function row(array $cells): Row
    {
        $values = [];
        foreach (self::COLUMNS as $key => $label) {
            $value = $cells[$key] ?? null;
            $style = null;
            if ($key === 'number' && $value !== null) {
                $value = (int) $value;
            }
            if ($value !== null && in_array($key, self::SUM_COLUMNS, true)) {
                $value = (float) $value;
                $style = (new Style)->setFormat('#,##0.00');
            }
            if ($key === 'seniority_percent' && $value !== null) {
                $value = (float) $value / 100;
                $style = (new Style)->setFormat('0.00%');
            }
            if (in_array($key, ['birth_date', 'hire_date', 'change_date'], true) && $value !== null) {
                $value = new DateTimeImmutable($value);
                $style = (new Style)->setFormat('dd/mm/yyyy');
            }
            $values[] = Cell::fromValue($value, $style);
        }

        return new Row($values);
    }
}
