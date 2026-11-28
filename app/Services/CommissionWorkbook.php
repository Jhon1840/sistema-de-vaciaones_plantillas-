<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

final class CommissionWorkbook
{
    private const HEADERS = ['cod empleado', 'sucursal', 'nombre', 'linea', 'porcentaje de comision', 'sueldo total'];

    /** @return array{sheet: string, rows: list<array{row_number: int, code: string, amount: string}>} */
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
                $matches = false;
                $rows = [];
                $seen = [];
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = $row->toArray();
                    if ($number === 1) {
                        $headings = array_map(fn ($cell): string => is_string($cell)
                            ? Str::lower(Str::ascii(Str::squish($cell))) : '', array_slice($cells, 0, 6));
                        $matches = $headings === self::HEADERS;
                        if (! $matches) {
                            break;
                        }

                        continue;
                    }
                    if (! array_filter($cells, fn ($cell): bool => $cell !== null && (! is_string($cell) || trim($cell) !== ''))) {
                        continue;
                    }
                    $codeCell = $cells[0] ?? null;
                    $code = is_string($codeCell) || is_int($codeCell) ? trim((string) $codeCell) : '';
                    if ($code === '' || mb_strlen($code) > 40) {
                        $this->reject("Fila {$number}: ingresa un código de empleado válido.");
                    }
                    if (isset($seen[$code])) {
                        $this->reject("Filas {$seen[$code]} y {$number}: el código de empleado {$code} está repetido.");
                    }
                    $seen[$code] = $number;
                    $cell = $row->getCellAtIndex(5);
                    $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell?->getValue();
                    $rows[] = ['row_number' => (int) $number, 'code' => $code, 'amount' => $this->amount($value, (int) $number)];
                }
                if ($matches) {
                    if ($rows === []) {
                        $this->reject('El Excel de comisiones no contiene filas de empleados.');
                    }

                    return ['sheet' => $sheet->getName(), 'rows' => $rows];
                }
            }
        } catch (OpenSpoutException) {
            $this->reject('No se pudo abrir el Excel de comisiones.');
        } finally {
            if ($opened) {
                $reader->close();
            }
        }

        $this->reject('Usa el formato de comisiones con los encabezados «cod empleado» y «sueldo total».');
    }

    private function amount(mixed $value, int $row): string
    {
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            $decimal = BigDecimal::of(is_float($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value);
        } elseif (is_string($value) && preg_match('/\A[+-]?\d{1,12}(?:[.,]\d{1,20})?\z/', trim($value))) {
            $decimal = BigDecimal::of(str_replace(',', '.', trim($value)));
        } else {
            $this->reject("Fila {$row}: «sueldo total» debe contener un importe numérico.");
        }
        $rounded = $decimal->toScale(2, RoundingMode::HalfUp);
        if ($rounded->abs()->isGreaterThan('999999999999.99')) {
            $this->reject("Fila {$row}: «sueldo total» supera el importe permitido.");
        }

        return (string) $rounded;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
