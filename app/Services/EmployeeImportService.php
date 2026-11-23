<?php

namespace App\Services;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;
use Throwable;

class EmployeeImportService
{
    public const COLUMNS = [
        'employee_code',
        'document_type',
        'identity_document',
        'identity_complement',
        'first_name',
        'middle_name',
        'first_surname',
        'second_surname',
        'married_surname',
        'date_of_birth',
        'hire_date',
        'seniority_date',
        'termination_date',
        'status',
    ];

    private const REQUIRED_COLUMNS = [
        'employee_code',
        'document_type',
        'identity_document',
        'first_name',
        'first_surname',
        'hire_date',
        'seniority_date',
        'status',
    ];

    private const MAX_ROWS = 5000;

    private const RULES = [
        'employee_code' => 'required|string|max:40',
        'document_type' => 'required|string|max:12',
        'identity_document' => 'required|string|max:60',
        'identity_complement' => 'nullable|string|max:12',
        'first_name' => 'required|string|max:100',
        'middle_name' => 'nullable|string|max:100',
        'first_surname' => 'required|string|max:100',
        'second_surname' => 'nullable|string|max:100',
        'married_surname' => 'nullable|string|max:100',
        'date_of_birth' => 'nullable|date_format:Y-m-d',
        'hire_date' => 'required|date_format:Y-m-d',
        'seniority_date' => 'required|date_format:Y-m-d',
        'termination_date' => 'nullable|date_format:Y-m-d',
        'status' => 'required|string|max:25',
    ];

    public function import(UploadedFile $file, int $companyId, User $actor): int
    {
        $rows = $this->readWorkbook($file);
        $this->assertUniqueEmployeeCodes($rows);

        $storagePath = null;

        try {
            $storagePath = Storage::disk('local')->putFileAs(
                'employee-imports',
                $file,
                Str::uuid().'.xlsx',
            );

            if (! $storagePath) {
                throw new RuntimeException('The uploaded workbook could not be stored.');
            }

            $checksum = hash_file('sha256', $file->getRealPath());
            if ($checksum === false) {
                throw new RuntimeException('The uploaded workbook checksum could not be calculated.');
            }

            DB::transaction(function () use ($rows, $companyId, $actor, $file, $storagePath, $checksum): void {
                $now = now();
                $batchId = DB::table('import_batches')->insertGetId([
                    'company_id' => $companyId,
                    'import_type' => 'EMPLOYEE',
                    'original_filename' => $this->safeOriginalFilename($file),
                    'file_checksum' => $checksum,
                    'storage_path' => $storagePath,
                    'column_mapping_json' => json_encode(array_combine(self::COLUMNS, self::COLUMNS), JSON_THROW_ON_ERROR),
                    'status' => 'COMMITTED',
                    'total_rows' => count($rows),
                    'accepted_rows' => count($rows),
                    'rejected_rows' => 0,
                    'actor_user_id' => $actor->id,
                    'committed_at' => $now,
                    'created_at' => $now,
                ]);

                $employeeRows = [];
                $importRows = [];

                foreach ($rows as $row) {
                    $employeeRows[] = [
                        ...$row['data'],
                        'company_id' => $companyId,
                        'user_id' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $importRows[] = [
                        'batch_id' => $batchId,
                        'row_number' => $row['row_number'],
                        'external_key' => $row['data']['employee_code'],
                        'row_data_json' => json_encode($row['data'], JSON_THROW_ON_ERROR),
                        'validation_errors_json' => null,
                        'status' => 'IMPORTED',
                    ];
                }

                foreach (array_chunk($employeeRows, 500) as $chunk) {
                    DB::table('employees')->insert($chunk);
                }
                foreach (array_chunk($importRows, 500) as $chunk) {
                    DB::table('import_rows')->insert($chunk);
                }
                DB::table('audit_logs')->insert([
                    'actor_user_id' => $actor->id,
                    'entity_type' => 'import_batch',
                    'entity_id' => $batchId,
                    'action' => 'employee_imported',
                    'old_values_json' => null,
                    'new_values_json' => json_encode([
                        'company_id' => $companyId,
                        'total_rows' => count($rows),
                        'accepted_rows' => count($rows),
                        'file_checksum' => $checksum,
                    ], JSON_THROW_ON_ERROR),
                    'request_id' => null,
                    'created_at' => $now,
                ]);
            });
        } catch (QueryException $exception) {
            if ($storagePath) {
                Storage::disk('local')->delete($storagePath);
            }

            if ($this->isUniqueConstraintViolation($exception)) {
                throw ValidationException::withMessages([
                    'file' => 'Uno o más códigos de empleado ya están registrados. No se importó ningún empleado.',
                ]);
            }

            throw $exception;
        } catch (Throwable $exception) {
            if ($storagePath) {
                Storage::disk('local')->delete($storagePath);
            }

            throw $exception;
        }

        return count($rows);
    }

    /** @return list<array{row_number: int, data: array<string, mixed>}> */
    private function readWorkbook(UploadedFile $file): array
    {
        $reader = new Reader;
        $isOpen = false;

        try {
            $reader->open($file->getRealPath());
            $isOpen = true;
            $rows = [];
            $rowNumber = 0;
            $headers = null;

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rowNumber++;
                    $values = array_map(fn ($cell) => $this->normalizeCell($cell->getValue()), $row->getCells());

                    if ($headers === null) {
                        $headers = array_map($this->normalizeHeader(...), $values);
                        $this->assertValidHeaders($headers);

                        continue;
                    }

                    if ($this->isBlankRow($values)) {
                        continue;
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        throw ValidationException::withMessages([
                            'file' => 'El archivo supera el máximo de '.self::MAX_ROWS.' filas de empleados.',
                        ]);
                    }

                    $data = [];
                    foreach (self::COLUMNS as $column) {
                        $index = array_search($column, $headers, true);
                        $data[$column] = $index === false ? null : ($values[$index] ?? null);
                    }
                    $data['status'] = is_string($data['status']) ? strtoupper($data['status']) : $data['status'];

                    $validator = Validator::make($data, self::RULES);
                    if ($validator->fails()) {
                        $this->throwRowErrors($rowNumber, $validator->errors()->all());
                    }

                    $rows[] = ['row_number' => $rowNumber, 'data' => $data];
                }

                break;
            }

            if ($headers === null) {
                throw ValidationException::withMessages(['file' => 'El archivo está vacío. Agregue los encabezados y los datos de los empleados.']);
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['file' => 'El archivo no contiene filas de empleados.']);
            }

            return $rows;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'file' => 'No se pudo leer el archivo. Use un XLSX válido basado en la plantilla.',
            ]);
        } finally {
            if ($isOpen) {
                $reader->close();
            }
        }
    }

    /** @param list<string|null> $headers */
    private function assertValidHeaders(array $headers): void
    {
        $headers = array_filter($headers, fn ($header) => $header !== null);
        if (count($headers) !== count(array_unique($headers))) {
            throw ValidationException::withMessages(['file' => 'El archivo contiene encabezados duplicados.']);
        }

        $missing = array_diff(self::REQUIRED_COLUMNS, $headers);
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => 'Faltan columnas obligatorias: '.implode(', ', $missing).'. Descargue la plantilla de empleados y vuelva a intentarlo. Si el archivo es de nómina, use Planillas mensuales.',
            ]);
        }
    }

    /** @param list<array{row_number: int, data: array<string, mixed>}> $rows */
    private function assertUniqueEmployeeCodes(array $rows): void
    {
        $codes = array_column(array_column($rows, 'data'), 'employee_code');
        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages([
                'file' => 'El archivo contiene códigos de empleado duplicados. No se importó ningún empleado.',
            ]);
        }

        $existingCodes = DB::table('employees')
            ->whereIn('employee_code', $codes)
            ->pluck('employee_code')
            ->all();

        if ($existingCodes !== []) {
            throw ValidationException::withMessages([
                'file' => 'Uno o más códigos de empleado ya están registrados. No se importó ningún empleado.',
            ]);
        }
    }

    private function normalizeCell(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeHeader(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return strtolower(trim(ltrim($value, "\xEF\xBB\xBF")));
    }

    /** @param list<string|null> $values */
    private function isBlankRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $errors */
    private function throwRowErrors(int $rowNumber, array $errors): never
    {
        $detail = implode('; ', array_slice($errors, 0, 5));
        throw ValidationException::withMessages([
            'file' => "Los datos de empleado en la fila {$rowNumber} no son válidos: {$detail}",
        ]);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return $exception->getCode() === '23505'
            && (str_contains($message, 'employees_employee_code_unique')
                || str_contains($message, 'employees_admin_code_unique')
                || str_contains($message, 'employees_company_id_employee_code_unique'));
    }

    private function safeOriginalFilename(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));

        return Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'employees.xlsx', 255, '');
    }
}
