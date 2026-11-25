<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollUpload;
use App\Services\OperatingCompany;
use App\Services\PayrollExcelOpeningView;
use App\Services\PayrollWorkbookPreview;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\Exception\ReaderException;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MonthlyPayrollController extends Controller
{
    public function index(OperatingCompany $company): View
    {
        $company->id();

        return view('admin.monthly-payroll');
    }

    public function store(Request $request, MonthlyPayrollUpload $upload, OperatingCompany $company): RedirectResponse
    {
        $input = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ], [
            'period.*' => 'Seleccione un mes válido.',
            'file.*' => 'Seleccione un archivo XLSX de hasta 10 MB.',
        ]);

        $upload->import($request->file('file'), $company->id(), (int) $request->user()->getAuthIdentifier(), $input['period']);

        return to_route('admin.payroll.index')->with('success', 'La planilla mensual se importó correctamente.');
    }

    public function close(Request $request, int $period, MonthlyPayrollPeriod $payroll, OperatingCompany $company): RedirectResponse
    {
        $input = $request->validate(['run_id' => ['required', 'integer', 'min:1']], [
            'run_id.*' => 'Seleccione una versión válida para cerrar el período.',
        ]);
        abort_unless(DB::table('payroll_periods')->where('id', $period)->where('company_id', $company->id())->exists(), 404);
        $payroll->close($period, (int) $input['run_id'], (int) $request->user()->getAuthIdentifier());

        return to_route('admin.payroll.index')->with('success', 'El período se cerró correctamente.');
    }

    public function show(Request $request, int $run, OperatingCompany $company, PayrollWorkbookPreview $preview): Response
    {
        $record = $this->sourceWorkbook($run, $company);
        $input = $request->validate([
            'sheet' => ['nullable', 'string', 'max:31'],
            'branch' => ['nullable', 'string', 'max:150'],
        ]);
        $branch = isset($input['branch']) ? mb_strtolower(trim($input['branch'])) : null;
        $page = max(1, $request->integer('page', 1));

        try {
            $data = $preview->read(
                Storage::disk('local')->path($record->storage_path),
                $input['sheet'] ?? null,
                $record->source_sheet,
                $page,
                $branch,
            );
        } catch (ReaderException) {
            abort(422, 'No se pudo abrir el archivo Excel de esta planilla.');
        }
        abort_if($data === null, 404);

        $rows = new LengthAwarePaginator($data['rows'], $data['total'], PayrollWorkbookPreview::PAGE_SIZE, $page, [
            'path' => $request->url(), 'query' => ['sheet' => $data['sheet'], 'branch' => $branch],
        ]);
        $period = ucfirst(CarbonImmutable::create($record->year, $record->month, 1)->settings(['locale' => 'es'])->isoFormat('MMMM YYYY'));

        return response()->view('admin.payroll-show', [
            'run' => $run, 'record' => $record, 'period' => $period, 'sheet' => $data['sheet'],
            'sheets' => $data['sheets'], 'columns' => $data['columns'], 'rows' => $rows,
            'branches' => $data['branches'], 'branch' => $branch,
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function report(Request $request, int $run, OperatingCompany $company, PayrollExcelOpeningView $openingView): StreamedResponse|BinaryFileResponse
    {
        $record = $this->sourceWorkbook($run, $company);
        $input = $request->validate(['branch' => ['prohibited'], 'vista' => ['nullable', 'in:inicio']]);

        $filename = basename(str_replace('\\', '/', (string) $record->original_filename)) ?: 'planilla.xlsx';
        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ];
        $disk = Storage::disk('local');
        if (($input['vista'] ?? null) === 'inicio') {
            $copy = $openingView->prepare($disk->path($record->storage_path));
            if ($copy !== null) {
                clearstatcache(true, $copy);

                return response()->download($copy, $filename, $headers)->deleteFileAfterSend(true);
            }
        }

        return $disk->download($record->storage_path, $filename, $headers);
    }

    private function sourceWorkbook(int $run, OperatingCompany $company): stdClass
    {
        $record = DB::table('payroll_runs as runs')
            ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
            ->join('import_batches as source', 'source.id', '=', 'runs.source_import_batch_id')
            ->where('runs.id', $run)
            ->where('periods.company_id', $company->id())
            ->whereColumn('source.company_id', 'periods.company_id')
            ->where('source.source_format', 'xlsx')
            ->first([
                'source.storage_path', 'source.original_filename', 'source.source_sheet',
                'periods.year', 'periods.month', 'runs.run_version',
            ]);

        abort_if($record === null || ! is_string($record->storage_path), 404);
        abort_unless(Storage::disk('local')->fileExists($record->storage_path), 404);

        return $record;
    }
}
