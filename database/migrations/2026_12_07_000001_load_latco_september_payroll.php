<?php

use App\Services\MonthlyPayrollUpload;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $filename = 'FORMATO PLANILLA DE SUELDOS SEPTEIMBRE.xlsx';
        $path = base_path('resources/excel/'.$filename);
        if (! is_readable($path)) {
            if (app()->environment('production')) {
                throw new RuntimeException("No se puede leer el Excel histórico {$filename}.");
            }

            return;
        }

        $sourcePath = null;
        try {
            DB::transaction(function () use ($path, $filename, &$sourcePath): void {
                $company = DB::table('companies')->where('code', 'LATCO')->lockForUpdate()->first();
                $upload = app(MonthlyPayrollUpload::class);
                $actor = DB::table('users')->where('email', 'carga-inicial-payroll@latco.invalid')->value('id');
                if ($company === null || $actor === null || $upload->openingBatch((int) $company->id) === null) {
                    throw new RuntimeException('Aplica la carga inicial de LATCO antes de importar el historial de septiembre.');
                }

                $period = DB::table('payroll_periods')->where([
                    'company_id' => $company->id, 'year' => 2026, 'month' => 9,
                ])->lockForUpdate()->first();
                if ($period?->status === 'CLOSED') {
                    if (DB::table('payroll_runs as r')->join('import_batches as b', 'b.id', '=', 'r.source_import_batch_id')
                        ->where('r.period_id', $period->id)->where('r.status', 'CLOSED')
                        ->where('b.file_checksum', hash_file('sha256', $path))->exists()) {
                        return;
                    }

                    throw new RuntimeException('Septiembre ya está cerrado con otra planilla.');
                }

                $file = new UploadedFile($path, $filename, test: true);
                $runId = $upload->import($file, (int) $company->id, (int) $actor, '2026-09', historical: true);
                $run = DB::table('payroll_runs')->find($runId);
                $sourcePath = DB::table('import_batches')->where('id', $run->source_import_batch_id)->value('storage_path');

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
        // Preserve the closed payroll and its source file.
    }
};
