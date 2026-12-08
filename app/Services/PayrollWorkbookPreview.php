<?php

namespace App\Services;

use App\Enums\PayrollAdvanceFilter;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;

final class PayrollWorkbookPreview
{
    public const PAGE_SIZE = 100;

    public function __construct(private MonthlyPayrollWorkbook $workbook) {}

    /** @return array{sheet: string, sheets: list<string>, columns: list<string>, branches: array<array-key, string>, advanceOptions: array<string, string>, rows: array<int, array<int, mixed>>, total: int}|null */
    public function read(string $path, ?string $requestedSheet, ?string $importedSheet, ?int $page, PayrollRowFilter $filter): ?array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);
            $sheets = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $sheets[] = $sheet->getName();
            }

            $selected = $requestedSheet ?? (in_array($importedSheet, $sheets, true) ? $importedSheet : $sheets[0] ?? null);
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() === $selected) {
                    return ['sheet' => $selected, 'sheets' => $sheets] + $this->readSheet($sheet, $page, $options->SHOULD_USE_1904_DATES, $filter);
                }
            }

            return null;
        } finally {
            unset($sheet);
            $reader->close();
        }
    }

    /** @return array{columns: list<string>, branches: array<array-key, string>, advanceOptions: array<string, string>, rows: array<int, array<int, mixed>>, total: int} */
    private function readSheet(Sheet $sheet, ?int $page, bool $uses1904Dates, PayrollRowFilter $filter): array
    {
        $legacy = mb_strtoupper(trim($sheet->getName())) === 'PLANILLA TOTAL';
        $offset = (($page ?? 1) - 1) * self::PAGE_SIZE;
        $header = null;
        $branchColumn = null;
        $categoryColumn = false;
        $amountColumn = false;
        $branches = [];
        $rows = [];
        $total = 0;
        $width = 0;

        foreach ($sheet->getRowIterator() as $number => $row) {
            if ($row->isEmpty()) {
                continue;
            }

            $cells = $row->getCells();
            $width = max($width, count($cells));
            if ($header === null && ($layout = $this->workbook->headerOffset($row->toArray(), $legacy)) !== null) {
                $header = array_map(fn ($cell): string => $this->display($cell->getValue()), $cells);
                $branchColumn = 2 + $layout;
                $normalized = array_map(fn (string $label): string => mb_strtoupper(trim($label)), $header);
                $categoryColumn = array_search('ANTICIPO', $normalized, true);
                $amountColumn = array_search('ANTICIPO SUELDO', $normalized, true);

                continue;
            }

            $branchName = $branchColumn === null ? '' : trim($this->display($this->value($cells[$branchColumn] ?? null)));
            $branchKey = PayrollRowFilter::branchKey($branchName);
            if ($branchKey !== '') {
                $branches[$branchKey] ??= $branchName;
            }
            if (! $filter->matches([
                'branch' => $branchName,
                'advance_flag' => $categoryColumn === false ? null : $this->display($this->value($cells[$categoryColumn] ?? null)),
                'advance' => $amountColumn === false ? null : $this->value($cells[$amountColumn] ?? null),
            ])) {
                continue;
            }

            if ($page === null || ($total >= $offset && $total < $offset + self::PAGE_SIZE)) {
                $values = [];
                foreach ($cells as $column => $cell) {
                    $value = $this->value($cell);
                    if (is_int($value) && str_starts_with(mb_strtoupper(trim($header[$column] ?? '')), 'FECHA ')) {
                        $date = ExcelDate::fromSerial($value, $uses1904Dates);
                        if ($date !== null) {
                            $value = new DateTimeImmutable($date);
                        }
                    }
                    $values[$column] = $page === null ? $value : $this->display($value);
                }
                $rows[$number] = $values;
            }
            $total++;
        }

        $columns = [];
        for ($column = 0; $column < $width; $column++) {
            $columns[] = trim($header[$column] ?? '') ?: $this->columnLabel($column);
        }

        asort($branches, SORT_NATURAL | SORT_FLAG_CASE);

        return ['columns' => $columns, 'branches' => $branches, 'rows' => $rows, 'total' => $total,
            'advanceOptions' => PayrollAdvanceFilter::options($categoryColumn !== false, $amountColumn !== false)];
    }

    private function value(?Cell $cell): mixed
    {
        return $cell instanceof FormulaCell ? $cell->getComputedValue() ?? $cell->getValue() : $cell?->getValue();
    }

    private function display(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof DateInterval => $value->format('%d d %H:%I:%S'),
            is_bool($value) => $value ? 'VERDADERO' : 'FALSO',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    private function columnLabel(int $index): string
    {
        $label = '';
        do {
            $label = chr(65 + $index % 26).$label;
            $index = intdiv($index, 26) - 1;
        } while ($index >= 0);

        return $label;
    }
}
