<?php

use App\Services\MonthlyPayrollUpload;
use App\Services\PayrollCalculation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $filename = 'PLANILLA DE SUELDOS DATA PLANA (1).xlsx';
        $path = base_path('resources/excel/'.$filename);
        if (app()->environment('testing')) {
            return;
        }
        if (! is_readable($path)) {
            if (app()->environment('production')) {
                throw new RuntimeException("No se puede leer el Excel inicial {$filename}.");
            }

            return;
        }

        $sourcePath = null;
        try {
            DB::transaction(function () use ($path, $filename, &$sourcePath): void {
                DB::table('companies')->insertOrIgnore(['code' => 'LATCO', 'legal_name' => 'LATCO']);
                $company = DB::table('companies')->where('code', 'LATCO')->lockForUpdate()->first();
                $periods = DB::table('payroll_periods')->where('company_id', $company->id)->where('year', 2026);
                $october = (clone $periods)->where('month', 10)->first();
                if ($october?->status === 'CLOSED') {
                    if (DB::table('payroll_runs as r')->join('import_batches as b', 'b.id', '=', 'r.source_import_batch_id')
                        ->where('r.period_id', $october->id)->where('b.file_checksum', hash_file('sha256', $path))->exists()) {
                        return;
                    }

                    throw new RuntimeException('Octubre ya está cerrado con otra planilla.');
                }

                $november = (clone $periods)->where('month', 11)->first();
                if ($november !== null && $november->status !== 'OPEN') {
                    throw new RuntimeException('Noviembre debe estar abierto para cargar la base de la planilla.');
                }
                $novemberId = $november->id ?? DB::table('payroll_periods')->insertGetId([
                    'company_id' => $company->id, 'year' => 2026, 'month' => 11,
                    'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'OPEN',
                ]);

                $actor = DB::table('users')->where('email', 'carga-inicial-payroll@latco.invalid')->value('id')
                    ?? DB::table('users')->insertGetId([
                        'name' => 'Carga inicial de planillas', 'email' => 'carga-inicial-payroll@latco.invalid',
                        'password' => Hash::make(Str::random(64)), 'active' => false,
                        'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                    ]);
                $file = new UploadedFile($path, $filename, test: true);
                $runId = app(MonthlyPayrollUpload::class)->import($file, (int) $company->id, (int) $actor, '2026-10', systemOpening: true);
                $run = DB::table('payroll_runs')->find($runId);
                $sourcePath = DB::table('import_batches')->where('id', $run->source_import_batch_id)->value('storage_path');
                $rows = DB::table('import_rows')->where('batch_id', $run->source_import_batch_id)->get();
                foreach ($rows as $row) {
                    $cells = json_decode($row->row_data_json, true, flags: JSON_THROW_ON_ERROR)['cells']
                        ?? throw new RuntimeException('El Excel inicial debe contener la planilla con la columna ANTICIPO.');
                    $key = ['period_id' => $novemberId, 'employee_id' => $row->employee_id];
                    $existing = DB::table('monthly_payroll_inputs')->where($key)->value('inputs');
                    $adjustments = json_decode($existing ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                    DB::table('monthly_payroll_inputs')->updateOrInsert($key, [
                        'inputs' => json_encode(array_diff_key($adjustments + $cells, array_flip(PayrollCalculation::CALCULATED_TOTALS)), JSON_THROW_ON_ERROR),
                    ]);
                }

                $closedAt = now('UTC');
                DB::table('payroll_runs')->where('id', $runId)->update(['status' => 'CLOSED', 'closed_at' => $closedAt]);
                DB::table('payroll_periods')->where('id', $run->period_id)->update([
                    'status' => 'CLOSED', 'closed_at' => $closedAt, 'closed_by_user_id' => $actor,
                ]);
            });
        } catch (Throwable $exception) {
            if ($sourcePath !== null) {
                Storage::disk('local')->delete($sourcePath);
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        // The initial payroll and subsequent edits are operational records.
    }
};
