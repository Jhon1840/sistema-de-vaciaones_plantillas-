<?php

use App\Services\MonthlyPayrollWorkbook;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('nationality', 100)->nullable();
        });

        $disk = Storage::disk('local');
        $workbook = app(MonthlyPayrollWorkbook::class);
        $batches = DB::table('import_batches as b')
            ->join('payroll_runs as r', 'r.source_import_batch_id', '=', 'b.id')
            ->where('b.source_format', 'xlsx')->whereNotNull('b.storage_path')
            ->distinct()->orderBy('b.id')->get(['b.id', 'b.company_id', 'b.storage_path', 'b.file_checksum']);

        foreach ($batches as $batch) {
            $path = $disk->path($batch->storage_path);
            if (! is_readable($path) || hash_file('sha256', $path) !== $batch->file_checksum) {
                continue;
            }

            $employees = DB::table('import_rows')->where('batch_id', $batch->id)
                ->whereNotNull('employee_id')->pluck('employee_id', 'row_number');
            foreach ($workbook->read($path)['rows'] as $row) {
                $employeeId = $employees->get($row['row_number']);
                if ($employeeId === null) {
                    continue;
                }

                foreach (['nationality', 'date_of_birth'] as $field) {
                    if ($row[$field] !== null) {
                        DB::table('employees')->where('company_id', $batch->company_id)->where('id', $employeeId)
                            ->whereNull($field)->update([$field => $row[$field]]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn('nationality');
        });
    }
};
