<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Generator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

final class AttendanceWorkbook
{
    /** @return Generator<array{row: int, code: string, branch: string, document: string, at: string, direction: string}> */
    public function rows(string $path): Generator
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $opened = false;
        $found = false;
        try {
            $reader->open($path);
            $opened = true;
            foreach ($reader->getSheetIterator() as $sheet) {
                $columns = null;
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = $row->toArray();
                    if (! array_filter($cells, fn ($cell) => $cell !== null && $cell !== '')) {
                        continue;
                    }
                    if ($columns === null) {
                        $columns = array_flip(array_map(fn ($cell) => is_string($cell) ? strtolower(trim($cell)) : '', $cells));
                        if (array_diff(['id_codemp', 'sucursal', 'marcaciones', 'nvoestado'], array_keys($columns))) {
                            break;
                        }
                        $found = true;

                        continue;
                    }
                    $get = fn (string $key): mixed => $cells[$columns[$key] ?? -1] ?? '';
                    $code = $this->text($get('id_codemp'));
                    $branch = self::branchKey($this->text($get('sucursal')));
                    $at = $this->timestamp($get('marcaciones'), $options->SHOULD_USE_1904_DATES);
                    if ($code === '' || mb_strlen($code) > 40 || $branch === '' || $at === null) {
                        throw ValidationException::withMessages(['file' => "Fila {$number}: se necesita ID_codEMP, sucursal y una fecha y hora válidas."]);
                    }
                    $type = $this->text($get('tipo'));
                    $state = strtolower($type !== '' ? $type : $this->text($get('nvoestado')));
                    $change = strtolower(Str::ascii($this->text($get('cambio'))));
                    $direction = match (true) {
                        in_array($change, ['invalido', 'repetido'], true) => 'review',
                        $state === 'm/ent' => 'in',
                        $state === 'm/sal' => 'out',
                        in_array($state, ['ent hrs ext', 'sal hrs ext'], true) => 'extra',
                        default => 'review',
                    };

                    yield [
                        'row' => (int) $number, 'code' => $code, 'branch' => $branch, 'at' => $at,
                        'document' => $this->text($get('ci')), 'direction' => $direction,
                    ];
                }
            }
            if (! $found) {
                throw ValidationException::withMessages(['file' => 'El Excel debe incluir las columnas ID_codEMP, Sucursal, Marcaciones y NvoEstado.']);
            }
        } catch (ReaderException) {
            throw ValidationException::withMessages(['file' => 'No se pudo abrir el archivo de marcaciones.']);
        } finally {
            if ($opened) {
                $reader->close();
            }
        }
    }

    public static function branchKey(string $value): string
    {
        $key = strtoupper(trim(preg_replace('/\s+/u', ' ', Str::ascii($value)) ?? ''));

        return $key === 'SANT CRUZ' ? 'SANTA CRUZ' : $key;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function timestamp(mixed $value, bool $uses1904Dates): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_int($value) || is_float($value)) {
            $wholeDays = (int) floor($value);
            $seconds = (int) round(($value - $wholeDays) * 86400);
            $date = ExcelDate::fromSerial($wholeDays + intdiv($seconds, 86400), $uses1904Dates);

            return $date === null ? null : $date.' '.gmdate('H:i:s', $seconds % 86400);
        }
        if (! is_string($value)) {
            return null;
        }
        $value = preg_replace('/\s+/u', ' ', trim(mb_strtolower($value)));
        $value = preg_replace('/\b([ap])\s*\.\s*m\s*\.?$/', '$1m', (string) $value);
        foreach (['d/m/Y h:i a', 'd/m/Y h:i:s a', 'd/m/Y H:i', 'd/m/Y H:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $at = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($at && DateTimeImmutable::getLastErrors() === false) {
                return $at->format('Y-m-d H:i:s');
            }
        }

        return null;
    }
}
