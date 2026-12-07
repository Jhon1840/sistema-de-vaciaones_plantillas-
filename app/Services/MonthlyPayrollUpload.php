<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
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

    public function openingBatch(int $companyId): ?int
    {
        $id = DB::table('import_batches')->where([
            'company_id' => $companyId, 'import_type' => 'SALARY', 'source_format' => 'xlsx', 'status' => 'COMMITTED',
        ])->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function openingAdvanceFlag(int $companyId, int $employeeId): ?string
    {
        $batchId = $this->openingBatch($companyId);
        if ($batchId === null) {
            return null;
        }
        $row = DB::table('import_rows')->where(['batch_id' => $batchId, 'employee_id' => $employeeId])
            ->selectRaw("row_number, row_data_json->>'advance_flag' as advance_flag")->first();

        if ($row === null) {
            return null;
        }

        return $row->advance_flag ?? $this->archivedAdvanceFlags($companyId, $batchId)[$row->row_number] ?? null;
    }

    /** @return array<int, string|null> */
    public function archivedAdvanceFlags(int $companyId, int $batchId): array
    {
        $source = DB::table('import_batches')->where('company_id', $companyId)->where('id', $batchId)
            ->first(['file_checksum', 'storage_path', 'source_sheet']);
        $disk = Storage::disk('local');
        if ($source === null || ! is_string($source->storage_path) || ! $disk->fileExists($source->storage_path)) {
            return [];
        }

        return Cache::remember("payroll-opening-advance:{$batchId}:{$source->file_checksum}", now()->addHour(), function () use ($disk, $source): array {
            $path = $disk->path($source->storage_path);
            if (hash_file('sha256', $path) !== $source->file_checksum) {
                return [];
            }
            try {
                $workbook = $this->workbook->read($path);
            } catch (ValidationException) {
                return [];
            }

            if ($workbook['sheet'] !== $source->source_sheet) {
                return [];
            }

            return array_column($workbook['rows'], 'advance_flag', 'row_number');
        });
    }

    public function import(UploadedFile $file, int $companyId, int $actorId, string $month, bool $systemOpening = false, bool $historical = false): int
    {
        ['sheet' => $sourceSheet, 'rows' => $rows] = $this->workbook->read($file->getPathname());
        $sourcePath = null;
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'America/La_Paz');
        $contents = $file->getContent();

        try {
            return DB::transaction(function () use ($file, $companyId, $actorId, $rows, $sourceSheet, $start, $contents, $systemOpening, $historical, &$sourcePath): int {
                $company = DB::table('companies')->where('active', true)->lockForUpdate()->find($companyId);
                if (! $company) {
                    $this->reject('La empresa no está disponible.');
                }
                if (! $systemOpening && ! $historical && $this->openingBatch($companyId) !== null) {
                    $this->reject('La empresa ya tiene una carga inicial de planillas.');
                }

                $period = DB::table('payroll_periods')->where([
                    'company_id' => $companyId, 'year' => $start->year, 'month' => $start->month,
                ])->lockForUpdate()->first();
                if ($period && $period->status !== 'OPEN') {
                    $this->reject('El período ya está cerrado.');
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
                $confirmedEmployees = [];
                $confirmedDocuments = [];

                foreach ($rows as $row) {
                    $ci = $this->identity($row['ci']);
                    if (isset($confirmedDocuments[$ci])) {
                        $this->reject("Fila {$row['row_number']}: el C.I. ya aparece en esta carga.");
                    }
                    $confirmedDocuments[$ci] = true;
                    $code = $row['employee_code'] ?? null;
                    $employee = $code === null ? null : $employeesByCode->get($code);
                    if ($employee === null) {
                        $matches = $employeesByDocument->get($ci, collect());
                        if ($matches->count() > 1) {
                            $this->reject("Fila {$row['row_number']}: el C.I. coincide con más de un empleado.");
                        }
                        $employee = $matches->first();
                    }
                    if (! $historical && $employee?->archived_at !== null) {
                        $this->reject("Fila {$row['row_number']}: el empleado está archivado.");
                    }
                    if (mb_strlen($row['ci']) > 60 || mb_strlen($row['branch']) > 150) {
                        $this->reject("Fila {$row['row_number']}: el C.I. o la sucursal supera la longitud permitida.");
                    }
                    if ($code !== null && mb_strlen($code) > 40) {
                        $this->reject("Fila {$row['row_number']}: el código de empleado supera la longitud permitida.");
                    }
                    $branch = DB::table('branches')->where('company_id', $companyId)
                        ->whereRaw('upper(trim(name)) = ?', [mb_strtoupper($row['branch'])])->orderBy('id')->first();
                    $branchId = $branch->id ?? DB::table('branches')->insertGetId([
                        'company_id' => $companyId, 'code' => 'PL-'.substr(hash('sha256', mb_strtoupper($row['branch'])), 0, 24),
                        'name' => $row['branch'],
                    ]);
                    $employeeId = $employee->id ?? DB::table('employees')->insertGetId([
                        'company_id' => $companyId, 'employee_code' => $code ?? 'CI-'.substr(hash('sha256', $companyId.':'.$ci), 0, 36),
                        'document_type' => 'CI', 'identity_document' => $row['ci'],
                        'first_name' => mb_substr($row['full_name'], 0, 100), 'first_surname' => '',
                        'hire_date' => $row['hire_date'], 'seniority_date' => $row['hire_date'],
                        'status' => $historical ? 'INACTIVE' : 'ACTIVE',
                        'archived_at' => $historical ? now('UTC') : null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if (isset($confirmedEmployees[$employeeId])) {
                        $this->reject("Fila {$row['row_number']}: el empleado ya aparece en esta carga.");
                    }
                    $confirmedEmployees[$employeeId] = true;
                    if (! $historical || $employee === null) {
                        foreach (['nationality', 'date_of_birth'] as $field) {
                            if ($row[$field] !== null) {
                                DB::table('employees')->where('id', $employeeId)->whereNull($field)->update([$field => $row[$field]]);
                            }
                        }
                        DB::table('employee_profiles')->insertOrIgnore([
                            'employee_id' => $employeeId, 'branch_id' => $branchId, 'full_name' => mb_substr($row['full_name'], 0, 255),
                        ]);
                        DB::table('employee_profiles')->where('employee_id', $employeeId)->whereNull('branch_id')
                            ->update(['branch_id' => $branchId]);
                    }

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
