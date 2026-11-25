<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MonthlyPayrollUpload
{
    public function __construct(
        private MonthlyPayrollWorkbook $workbook,
        private PayrollImportService $payroll,
    ) {}

    public function import(UploadedFile $file, int $companyId, int $actorId, string $month): int
    {
        ['sheet' => $sourceSheet, 'rows' => $rows] = $this->workbook->read($file->getPathname());
        $sourcePath = null;
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'America/La_Paz');
        $contents = $file->getContent();

        try {
            return DB::transaction(function () use ($file, $companyId, $actorId, $rows, $sourceSheet, $start, $contents, &$sourcePath): int {
                $company = DB::table('companies')->where('active', true)->lockForUpdate()->find($companyId);
                if (! $company) {
                    $this->reject('La empresa no está disponible.');
                }

                $period = DB::table('payroll_periods')->where([
                    'company_id' => $companyId, 'year' => $start->year, 'month' => $start->month,
                ])->lockForUpdate()->first();
                if ($period && $period->status !== 'OPEN') {
                    $this->reject('El período ya está cerrado.');
                }

                $duplicate = $period && DB::table('payroll_runs as runs')
                    ->join('import_batches as batches', 'batches.id', '=', 'runs.source_import_batch_id')
                    ->where('runs.period_id', $period->id)
                    ->where('batches.file_checksum', hash('sha256', $contents))
                    ->exists();
                if ($duplicate) {
                    $this->reject('Este archivo ya fue importado en el período seleccionado.');
                }

                $periodId = $period->id ?? DB::table('payroll_periods')->insertGetId([
                    'company_id' => $companyId, 'year' => $start->year, 'month' => $start->month,
                    'period_start' => $start->toDateString(), 'period_end' => $start->endOfMonth()->toDateString(),
                    'status' => 'OPEN',
                ]);
                $batchId = $this->payroll->registerSource($companyId, $actorId, $file->getClientOriginalName(), 'xlsx', $contents);
                $sourcePath = DB::table('import_batches')->where('id', $batchId)->value('storage_path');
                $employees = DB::table('employees')->where('company_id', $companyId)
                    ->whereRaw('upper(document_type) = ?', ['CI'])
                    ->get(['id', 'employee_code', 'identity_document', 'identity_complement', 'archived_at']);
                $employeesByCode = $employees->keyBy('employee_code');
                $employeesByDocument = $employees->groupBy(
                    fn (object $employee): string => $this->identity($employee->identity_document.($employee->identity_complement ? '-'.$employee->identity_complement : '')),
                );
                $confirmation = [];

                foreach ($rows as $row) {
                    $ci = $this->identity($row['ci']);
                    $code = $row['employee_code'] ?? null;
                    if ($code !== null) {
                        $employee = $employeesByCode->get($code);
                        if ($employee === null) {
                            $this->reject("Fila {$row['row_number']}: el código no corresponde a un empleado de la empresa.");
                        }
                    } else {
                        $matches = $employeesByDocument->get($ci, collect());
                        if ($matches->count() > 1) {
                            $this->reject("Fila {$row['row_number']}: el C.I. coincide con más de un empleado.");
                        }
                        $employee = $matches->first();
                    }
                    if ($employee?->archived_at !== null) {
                        $this->reject("Fila {$row['row_number']}: el empleado está archivado.");
                    }
                    if (mb_strlen($row['ci']) > 60 || mb_strlen($row['branch']) > 150) {
                        $this->reject("Fila {$row['row_number']}: el C.I. o la sucursal supera la longitud permitida.");
                    }
                    $branch = DB::table('branches')->where('company_id', $companyId)
                        ->whereRaw('upper(trim(name)) = ?', [mb_strtoupper($row['branch'])])->orderBy('id')->first();
                    $branchId = $branch->id ?? DB::table('branches')->insertGetId([
                        'company_id' => $companyId, 'code' => 'PL-'.substr(hash('sha256', mb_strtoupper($row['branch'])), 0, 24),
                        'name' => $row['branch'],
                    ]);
                    $employeeId = $employee->id ?? DB::table('employees')->insertGetId([
                        'company_id' => $companyId, 'employee_code' => 'CI-'.substr(hash('sha256', $companyId.':'.$ci), 0, 36),
                        'document_type' => 'CI', 'identity_document' => $row['ci'],
                        'first_name' => mb_substr($row['full_name'], 0, 100), 'first_surname' => '',
                        'hire_date' => $row['hire_date'], 'seniority_date' => $row['hire_date'],
                        'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $sourceRowId = DB::table('import_rows')->insertGetId([
                        'batch_id' => $batchId, 'row_number' => $row['row_number'], 'external_key' => $code ?? $row['ci'],
                        'employee_id' => $employeeId, 'row_data_json' => json_encode($row, JSON_THROW_ON_ERROR),
                        'status' => 'VALIDATED',
                    ]);
                    $confirmation[] = [
                        'employee_id' => $employeeId, 'source_row_id' => $sourceRowId, 'historical' => $row['historical'],
                        'snapshot' => [
                            'branch_id' => $branchId, 'branch' => $row['branch'], 'identity_document' => $row['ci'],
                            'full_name' => $row['full_name'], 'hire_date' => $row['hire_date'],
                        ],
                    ];
                }

                DB::table('import_batches')->where('id', $batchId)->update([
                    'status' => 'VALIDATED', 'source_sheet' => $sourceSheet, 'total_rows' => count($confirmation),
                ]);

                return $this->payroll->confirm($batchId, $periodId, $actorId, $confirmation);
            });
        } catch (Throwable $exception) {
            if ($sourcePath !== null) {
                Storage::disk('local')->delete($sourcePath);
            }

            throw $exception;
        }
    }

    private function identity(string $value): string
    {
        return mb_strtoupper(trim($value));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
