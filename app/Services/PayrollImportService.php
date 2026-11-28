<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Stages private source files and atomically confirms normalized payroll rows.
 * Amount inputs are decimal strings or null; null is missing and "0" is a real value.
 */
class PayrollImportService
{
    public const COMMISSIONS = 'COMMISSIONS';

    public function registerSource(
        int $companyId,
        int $actorUserId,
        string $filename,
        string $format,
        string $contents,
        string $importType = 'SALARY',
    ): int {
        $disk = Storage::disk('local');
        $path = 'payroll-imports/'.Str::uuid().'.source';
        if (! $disk->put($path, $contents, 'private')) {
            throw new RuntimeException('Unable to store payroll import source.');
        }

        try {
            return DB::transaction(function () use ($companyId, $actorUserId, $filename, $format, $contents, $path, $importType): int {
                $companyExists = DB::table('companies')->where('id', $companyId)->exists();
                $actorExists = DB::table('users')->where('id', $actorUserId)->exists();
                if (! $companyExists || ! $actorExists) {
                    throw ValidationException::withMessages(['source' => 'Company and uploader must exist.']);
                }

                return (int) DB::table('import_batches')->insertGetId([
                    'company_id' => $companyId,
                    'import_type' => $importType,
                    'original_filename' => Str::substr(basename(str_replace('\\', '/', $filename)), 0, 255),
                    'file_checksum' => hash('sha256', $contents),
                    'storage_path' => $path,
                    'status' => 'UPLOADED',
                    'actor_user_id' => $actorUserId,
                    'source_format' => strtolower($format),
                    'source_uploaded_at' => now('UTC'),
                    'created_at' => now('UTC'),
                ]);
            });
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
    }

    /**
     * The calling import adapter must authorize the actor and stage all validated rows before confirmation.
     *
     * @param  array<int, array{employee_id:int, source_row_id:int, currency?:string, historical?:array<string, string|null>, snapshot?:array<string, mixed>, lines?:array<int, array{concept_id:int, concept_rule_id?:int|null, concept_code_snapshot:string, concept_label_snapshot:string, quantity?:string, unit_rate?:string|null, amount:string, source_type?:string|null, source_id?:int|null}>}>  $rows
     */
    public function confirm(int $batchId, int $periodId, int $actorUserId, array $rows, array $calculationConfig = []): int
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['rows' => 'At least one payroll row is required.']);
        }

        foreach ($rows as $index => $row) {
            if (! is_int($row['employee_id'] ?? null) || ! is_int($row['source_row_id'] ?? null)) {
                throw ValidationException::withMessages(["rows.{$index}" => 'Employee and source row IDs are required.']);
            }
            foreach (($row['historical'] ?? []) as $field => $amount) {
                if ($amount !== null && (! is_string($amount) || ! preg_match('/^-?\d+(\.\d{1,4})?$/', $amount))) {
                    throw ValidationException::withMessages(["rows.{$index}.historical.{$field}" => 'Amounts must be decimal strings with up to four fractional digits or null.']);
                }
            }
        }

        return DB::transaction(function () use ($batchId, $periodId, $actorUserId, $rows, $calculationConfig): int {
            $batch = DB::table('import_batches')->where('id', $batchId)->lockForUpdate()->first();
            $period = DB::table('payroll_periods')->where('id', $periodId)->lockForUpdate()->first();
            if (! $batch || ! $period || $batch->import_type !== 'SALARY' || $batch->status !== 'VALIDATED') {
                throw ValidationException::withMessages(['batch' => 'A validated salary batch and existing payroll period are required.']);
            }
            if ((int) $batch->company_id !== (int) $period->company_id) {
                throw ValidationException::withMessages(['period' => 'Import and payroll period must belong to the same company.']);
            }
            if (! DB::table('users')->where('id', $actorUserId)->exists()) {
                throw ValidationException::withMessages(['actor' => 'The confirming user does not exist.']);
            }

            $sourceRows = DB::table('import_rows')->where('batch_id', $batchId)
                ->where('status', 'VALIDATED')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sourceIds = array_column($rows, 'source_row_id');
            sort($sourceIds);
            if ($sourceIds !== $sourceRows->keys()->all()) {
                throw ValidationException::withMessages(['rows' => 'Confirmation must include every validated source row exactly once.']);
            }

            $version = (int) DB::table('payroll_runs')->where('period_id', $periodId)->max('run_version') + 1;
            $runId = (int) DB::table('payroll_runs')->insertGetId([
                'period_id' => $periodId,
                'run_version' => $version,
                'status' => 'DRAFT',
                'calculation_config_json' => json_encode($calculationConfig, JSON_THROW_ON_ERROR),
                'generated_by_user_id' => $actorUserId,
                'generated_at' => now('UTC'),
                'source_import_batch_id' => $batchId,
            ]);

            foreach ($rows as $row) {
                $sourceRowId = $row['source_row_id'];
                $source = $sourceRows->get($sourceRowId);
                if ($source->employee_id !== null && (int) $source->employee_id !== $row['employee_id']) {
                    throw ValidationException::withMessages(['rows' => 'Employee must match the validated source row.']);
                }
                $employee = DB::table('employees')->where('id', $row['employee_id'])->where('company_id', $batch->company_id)->first();
                if (! $employee) {
                    throw ValidationException::withMessages(['rows' => 'Each employee must belong to the import company.']);
                }

                $itemValues = [
                    'run_id' => $runId,
                    'employee_id' => $row['employee_id'],
                    'salary_snapshot' => $row['historical']['haber_basico'] ?? '0',
                    'currency' => $row['currency'] ?? 'BOB',
                    'worked_days' => 0,
                    'contributed_days' => 0,
                    'unjustified_absence_days' => 0,
                    'late_distinct_days' => 0,
                    'late_discount_equivalent_days' => 0,
                    'total_earnings' => $row['historical']['total_ganado'] ?? '0',
                    'total_deductions' => $row['historical']['total_descuentos'] ?? '0',
                    'employer_contributions' => 0,
                    'net_pay' => $row['historical']['liquido_pagable'] ?? '0',
                    'snapshot_json' => json_encode($row['snapshot'] ?? [], JSON_THROW_ON_ERROR),
                    'source_import_row_id' => $sourceRowId,
                    'historical_snapshot_json' => json_encode($row['historical'] ?? [], JSON_THROW_ON_ERROR),
                ];
                $historicalFields = ['saldo_credito_fiscal', 'haber_basico', 'sueldo_basico', 'bono_antiguedad', 'importe_horas_extras', 'bono_produccion', 'otros_bonos', 'importe_dominicales', 'total_ganado', 'descuento_afp', 'descuento_rc_iva', 'otros_descuentos', 'anticipo_sueldo', 'total_descuentos', 'liquido_pagable'];
                foreach ($historicalFields as $field) {
                    $itemValues['historical_'.$field] = null;
                }
                foreach (($row['historical'] ?? []) as $field => $value) {
                    if (! in_array($field, $historicalFields, true)) {
                        throw ValidationException::withMessages(['rows' => "Unknown historical amount field: {$field}."]);
                    }
                    $itemValues['historical_'.$field] = $value;
                }
                $itemId = (int) DB::table('payroll_items')->insertGetId($itemValues);

                foreach (($row['lines'] ?? []) as $line) {
                    DB::table('payroll_item_lines')->insert([
                        'payroll_item_id' => $itemId,
                        'concept_id' => $line['concept_id'],
                        'concept_rule_id' => $line['concept_rule_id'] ?? null,
                        'concept_code_snapshot' => $line['concept_code_snapshot'],
                        'concept_label_snapshot' => $line['concept_label_snapshot'],
                        'quantity' => $line['quantity'] ?? '1',
                        'unit_rate' => $line['unit_rate'] ?? null,
                        'amount' => $line['amount'],
                        'source_type' => $line['source_type'] ?? null,
                        'source_id' => $line['source_id'] ?? null,
                    ]);
                }
                DB::table('import_rows')->where('id', $sourceRowId)->update([
                    'employee_id' => $row['employee_id'],
                    'status' => 'IMPORTED',
                    'processed_at' => now('UTC'),
                ]);
            }

            DB::table('import_batches')->where('id', $batchId)->update([
                'status' => 'COMMITTED',
                'accepted_rows' => count($rows),
                'valid_rows' => count($rows),
                'imported_rows' => count($rows),
                'committed_at' => now('UTC'),
                'confirmed_by_user_id' => $actorUserId,
                'confirmed_at' => now('UTC'),
                'finished_at' => now('UTC'),
            ]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $actorUserId,
                'entity_type' => 'payroll_run',
                'entity_id' => $runId,
                'action' => 'import_confirmed',
                'old_values_json' => null,
                'new_values_json' => json_encode(['batch_id' => $batchId, 'period_id' => $periodId, 'run_version' => $version, 'row_count' => count($rows)], JSON_THROW_ON_ERROR),
                'request_id' => null,
                'created_at' => now('UTC'),
            ]);

            return $runId;
        }, 3);
    }
}
