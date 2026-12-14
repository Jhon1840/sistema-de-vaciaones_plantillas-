<?php

namespace App\Console\Commands;

use App\Services\MonthlyPayrollWorkbook;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;

final class ImportOctoberPensionRegimes extends Command
{
    protected $signature = 'payroll:import-october-pension {reference?} {original?}';

    protected $description = 'Vincular los regímenes y conservar la precisión original de octubre de LATCO';

    public function handle(MonthlyPayrollWorkbook $workbook): int
    {
        $reference = $this->argument('reference') ?? resource_path('excel/formatos.xlsx');
        $original = $this->argument('original') ?? resource_path('excel/PLANILLA DE SUELDOS DATA PLANA (1).xlsx');
        $batch = DB::table('payroll_runs as r')
            ->join('payroll_periods as p', 'p.id', '=', 'r.period_id')
            ->join('companies as c', 'c.id', '=', 'p.company_id')
            ->join('import_batches as b', 'b.id', '=', 'r.source_import_batch_id')
            ->where(['c.code' => 'LATCO', 'p.year' => 2026, 'p.month' => 10, 'r.status' => 'CLOSED'])
            ->orderByDesc('r.run_version')->first(['b.id', 'b.file_checksum']);
        if ($batch === null || ! is_readable($original) || hash_file('sha256', $original) !== $batch->file_checksum) {
            $this->error('El Excel original debe coincidir con la importación cerrada de octubre.');

            return self::FAILURE;
        }

        $regimes = $this->referenceRows($reference);
        $source = $workbook->read($original)['rows'];
        $stored = DB::table('import_rows')->where('batch_id', $batch->id)->get()->keyBy('row_number');
        if (count($source) !== count($regimes) || count($source) !== $stored->count() || $source === []) {
            throw new RuntimeException('La cantidad de empleados difiere entre los archivos y el cierre.');
        }

        DB::transaction(function () use ($source, $stored, $regimes): void {
            foreach ($source as $row) {
                $code = $row['employee_code'] ?? null;
                $record = $stored->get($row['row_number']);
                $regime = $regimes[$code] ?? null;
                if ($record?->employee_id === null || $regime === null || $code !== (string) $record->external_key
                    || $this->documentBase($row['ci']) !== $regime['document']) {
                    throw new RuntimeException("No se pudo confirmar el código y CI de la fila {$row['row_number']}.");
                }
                DB::table('employee_pension_regimes')->insertOrIgnore([
                    'employee_id' => $record->employee_id, 'effective_month' => '2026-10-01',
                    'retired' => $regime['retired'], 'contributes' => $regime['contributes'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $data = json_decode($record->row_data_json, true, flags: JSON_THROW_ON_ERROR);
                if (! isset($data['original_amounts'])) {
                    $data['original_amounts'] = $row['original_amounts'];
                    DB::table('import_rows')->where('id', $record->id)
                        ->update(['row_data_json' => json_encode($data, JSON_THROW_ON_ERROR)]);
                }
            }
        });

        $this->info(count($source).' empleados cotejados por código y CI.');

        return self::SUCCESS;
    }

    private function referenceRows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() !== 'MINISTERIO DE TRABAJO-MENSUAL') {
                    continue;
                }
                foreach ($sheet->getRowIterator() as $index => $row) {
                    $cells = $row->toArray();
                    if ($index === 1 || blank($cells[1] ?? null)) {
                        continue;
                    }
                    $code = trim((string) $cells[1]);
                    $document = $this->documentBase((string) ($cells[3] ?? ''));
                    $retired = (string) ($cells[11] ?? '');
                    $contributes = (string) ($cells[12] ?? '');
                    if (isset($rows[$code]) || $document === ''
                        || ! in_array($retired, ['0', '1'], true) || ! in_array($contributes, ['0', '1'], true)) {
                        throw new RuntimeException("Régimen o código inválido en la fila {$index}.");
                    }
                    $rows[$code] = ['document' => $document, 'retired' => $retired === '1', 'contributes' => $contributes === '1'];
                }
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    private function documentBase(string $value): string
    {
        return preg_match('/^\s*(\d+)/', $value, $matches) ? $matches[1] : '';
    }
}
