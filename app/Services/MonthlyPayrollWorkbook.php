<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

final class MonthlyPayrollWorkbook
{
    private const HEADERS = [
        'C' => 'SUCURSAL',
        'D' => 'C.I.',
        'H' => 'APELLIDOS Y NOMBRES',
        'N' => 'FECHA INGRESO',
    ];

    private const FLAT_HEADERS = [
        'B' => 'CODIGO DE EMPLEADO',
        'D' => 'SUCURSAL',
        'E' => 'C.I.',
        'I' => 'APELLIDOS Y NOMBRES',
        'O' => 'FECHA INGRESO',
    ];

    private const AMOUNTS = [
        5 => 'saldo_credito_fiscal', 16 => 'haber_basico', 18 => 'sueldo_basico', 20 => 'bono_antiguedad',
        22 => 'importe_horas_extras', 23 => 'bono_produccion', 24 => 'otros_bonos', 26 => 'importe_dominicales',
        27 => 'total_ganado', 28 => 'descuento_afp', 29 => 'descuento_rc_iva', 30 => 'otros_descuentos',
        31 => 'anticipo_sueldo', 32 => 'total_descuentos', 33 => 'liquido_pagable',
    ];

    private const ABSENCE_DISCOUNT_COLUMN = 31;

    /** @return array{sheet: string, rows: list<array{row_number: int, employee_code?: string, advance_flag?: string|null, branch: string, ci: string, full_name: string, hire_date: string, nationality: ?string, date_of_birth: ?string, historical: array<string, string|null>, cells?: array<string, string>}>} */
    public function read(string $path): array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $opened = false;

        try {
            $reader->open($path);
            $opened = true;
            foreach ($reader->getSheetIterator() as $sheet) {
                $legacySheet = mb_strtoupper(trim($sheet->getName())) === 'PLANILLA TOTAL';
                $offset = null;
                $hasAdvanceFlag = false;
                $hasAbsenceDiscount = false;
                $hasNationality = $hasBirthDate = false;
                $rows = [];
                $seen = [];
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = $row->toArray();
                    if ($offset === null) {
                        $offset = $this->headerOffset($cells, $legacySheet);
                        $hasAdvanceFlag = $offset === 1 && mb_strtoupper($this->text($cells[2] ?? null)) === 'ANTICIPO';
                        $hasAbsenceDiscount = $offset === 1 && in_array(
                            mb_strtoupper($this->text($cells[self::ABSENCE_DISCOUNT_COLUMN] ?? null)),
                            [GeneratedPayrollWorkbook::COLUMNS['absence_discount'], 'DESCUENTO POR DÍAS', 'DESCUENTOS POR FALTAS'],
                            true,
                        );
                        $hasNationality = $offset !== null && mb_strtoupper($this->text($cells[8 + $offset] ?? null)) === 'NAC.';
                        $hasBirthDate = $offset !== null && mb_strtoupper($this->text($cells[9 + $offset] ?? null)) === 'FECHA DE NACIM.';

                        continue;
                    }

                    $ordinal = $cells[$offset === 1 ? 0 : 1] ?? null;
                    if ((! is_string($ordinal) && ! is_int($ordinal)) || ! ctype_digit(trim((string) $ordinal))) {
                        continue;
                    }

                    $branch = $this->text($cells[2 + $offset] ?? null);
                    $ci = $this->text($cells[3 + $offset] ?? null);
                    $name = $this->text($cells[7 + $offset] ?? null);
                    $hireDate = $this->date($cells[13 + $offset] ?? null, $options->SHOULD_USE_1904_DATES);
                    if ($branch === '' || $ci === '' || $name === '' || $hireDate === null) {
                        $this->fail("Fila {$number}: complete la sucursal, el C.I., el nombre y la fecha de ingreso.");
                    }
                    $code = $offset === 1 ? $this->text($cells[1] ?? null) : null;
                    if ($code === '') {
                        $this->fail("Fila {$number}: complete el código de empleado.");
                    }

                    $identity = $code ?? mb_strtoupper($ci);
                    if (isset($seen[$identity])) {
                        $field = $code === null ? 'el C.I.' : 'el código de empleado';
                        $this->fail("Fila {$number}: {$field} ya aparece en la fila {$seen[$identity]}.");
                    }
                    $seen[$identity] = $number;
                    $historical = [];
                    $originalAmounts = [];
                    foreach (self::AMOUNTS as $column => $field) {
                        $index = $column + $offset;
                        $cell = $row->getCellAtIndex($index + (int) ($hasAbsenceDiscount && $index >= self::ABSENCE_DISCOUNT_COLUMN));
                        $amount = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell?->getValue();
                        if ($cell instanceof FormulaCell && $amount === null) {
                            $this->fail("Fila {$number}: hay una fórmula sin resultado guardado. Abra y guarde el archivo en Excel antes de importarlo.");
                        }
                        if ($amount === null || $amount === '') {
                            $historical[$field] = null;
                        } elseif (is_int($amount) || is_float($amount)) {
                            $historical[$field] = number_format($amount, 4, '.', '');
                        } elseif (is_string($amount) && preg_match('/^-?\d+(\.\d{1,4})?$/D', trim($amount))) {
                            $historical[$field] = trim($amount);
                        } else {
                            $this->fail("Fila {$number}: hay un importe inválido en la planilla.");
                        }
                        $originalAmounts[$field] = is_float($amount)
                            ? json_encode($amount, JSON_THROW_ON_ERROR)
                            : ($historical[$field] === null ? null : trim((string) $amount));
                    }
                    $advanceFlag = $hasAdvanceFlag ? $this->text($cells[2] ?? null) : '';
                    $nationality = $hasNationality ? $this->text($cells[8 + $offset] ?? null) : '';
                    $birthCell = $hasBirthDate ? ($cells[9 + $offset] ?? null) : null;
                    $birthDate = $this->date($birthCell, $options->SHOULD_USE_1904_DATES);
                    if (mb_strlen($nationality) > 100 || ($birthCell !== null && $birthCell !== '' && $birthDate === null)) {
                        $this->fail("Fila {$number}: revise la nacionalidad y la fecha de nacimiento.");
                    }
                    $rows[] = [
                        'row_number' => (int) $number, 'branch' => $branch, 'ci' => $ci, 'full_name' => $name,
                        'hire_date' => $hireDate, 'historical' => $historical,
                        'nationality' => $nationality === '' ? null : $nationality, 'date_of_birth' => $birthDate,
                        ...($code === null ? [] : ['employee_code' => $code]),
                        'original_amounts' => $originalAmounts,
                        ...($hasAdvanceFlag ? ['advance_flag' => $advanceFlag === '' ? null : $advanceFlag] : []),
                        ...($hasAdvanceFlag ? ['cells' => $this->openingCells($row, $options->SHOULD_USE_1904_DATES, $hasAbsenceDiscount)] : []),
                    ];
                }

                if ($offset === null) {
                    continue;
                }
                if ($rows === []) {
                    $this->fail('La planilla no contiene filas de empleados.');
                }

                return ['sheet' => $sheet->getName(), 'rows' => $rows];
            }

            $this->fail('No se encontraron los encabezados de la planilla de sueldos.');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->fail('No se pudo leer el archivo. Verifique que sea una planilla XLSX válida.');
        } finally {
            if ($opened) {
                unset($sheet);
                $reader->close();
            }
        }
    }

    /** @return array<string, string> */
    private function openingCells(Row $row, bool $uses1904Dates, bool $hasAbsenceDiscount): array
    {
        $cells = [];
        $columns = GeneratedPayrollWorkbook::COLUMNS;
        if (! $hasAbsenceDiscount) {
            unset($columns['absence_discount']);
        }
        foreach (array_keys($columns) as $index => $key) {
            $cell = $row->getCellAtIndex($index);
            $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell?->getValue();
            $type = GeneratedPayrollWorkbook::cellInputType($key);
            $value = match (true) {
                $type === 'date' => $this->date($value, $uses1904Dates),
                $key === 'seniority_percent' && is_numeric($value) => rtrim(rtrim(number_format((float) $value * 100, 4, '.', ''), '0'), '.'),
                $type === 'number' && is_numeric($value) => number_format((float) $value, $key === 'number' ? 0 : 2, '.', ''),
                default => $this->text($value),
            };
            if ($value !== null && $value !== '') {
                $cells[$key] = $value;
            }
        }

        return $cells;
    }

    /** @param array<int, mixed> $cells */
    public function headerOffset(array $cells, bool $legacySheet): ?int
    {
        if ($this->isHeader($cells, self::FLAT_HEADERS)) {
            return 1;
        }

        return $legacySheet && $this->isHeader($cells, self::HEADERS) ? 0 : null;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, string>  $headers
     */
    private function isHeader(array $cells, array $headers): bool
    {
        foreach ($headers as $column => $name) {
            if (mb_strtoupper($this->text($cells[ord($column) - ord('A')] ?? null)) !== $name) {
                return false;
            }
        }

        return true;
    }

    private function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }

    private function date(mixed $value, bool $uses1904Dates): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_int($value)) {
            return ExcelDate::fromSerial($value, $uses1904Dates);
        }
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
