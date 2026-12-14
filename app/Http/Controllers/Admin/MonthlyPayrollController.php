<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\GeneratedPayrollWorkbook;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollUpload;
use App\Services\OperatingCompany;
use App\Services\PayrollCalculation;
use App\Services\PayrollExcelOpeningView;
use App\Services\PayrollRowFilter;
use App\Services\PayrollSlip;
use App\Services\PayrollWorkbookPreview;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\Exception\ReaderException;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MonthlyPayrollController extends Controller
{
    public function index(Request $request, OperatingCompany $company, MonthlyPayrollPeriod $payroll): Response|RedirectResponse
    {
        $input = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        if (isset($input['month'])) {
            return to_route('admin.payroll.month.show', $input['month']);
        }

        return response()->view('admin.monthly-payroll', [
            'months' => $payroll->months($company->id()),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function month(Request $request, string $month, OperatingCompany $company, MonthlyPayrollPeriod $payroll): Response|RedirectResponse
    {
        $start = $payroll->start($month);
        if (Gate::allows('payroll.report') && ! ($request->boolean('gestionar') && Gate::allows('payroll.reopen'))) {
            $legacy = DB::table('payroll_runs as runs')
                ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
                ->join('import_batches as source', 'source.id', '=', 'runs.source_import_batch_id')
                ->where(['periods.company_id' => $company->id(), 'periods.status' => 'CLOSED',
                    'periods.year' => $start->year, 'periods.month' => $start->month,
                    'runs.status' => 'CLOSED', 'source.source_format' => 'xlsx'])
                ->whereColumn('source.company_id', 'periods.company_id')->whereNotNull('source.storage_path')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payroll_runs as later')
                    ->whereColumn('later.period_id', 'periods.id')->whereColumn('later.run_version', '>', 'runs.run_version')
                    ->where('later.status', 'CLOSED'))
                ->orderByDesc('runs.run_version')->value('runs.id');
            if ($legacy !== null) {
                return to_route('admin.payroll.show', $legacy);
            }
        }

        return response()->view('admin.monthly-payroll-show', ['month' => $month], 200, ['Cache-Control' => 'private, no-store']);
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

        return to_route('admin.payroll.index')->with('success', 'La carga inicial se completó correctamente.');
    }

    public function monthReport(Request $request, string $month, MonthlyPayrollPeriod $payroll, OperatingCompany $company, GeneratedPayrollWorkbook $workbook): BinaryFileResponse
    {
        $filter = PayrollRowFilter::fromInput($request->validate(PayrollRowFilter::rules()));
        $preview = $payroll->preview($company->id(), $payroll->start($month));
        $rows = array_values(array_filter($preview['rows'], fn (array $row): bool => $filter->matches($row['cells'])));
        abort_if($rows === [], 404);

        return $workbook->download($month, $rows);
    }

    public function afpFormulas(Request $request, OperatingCompany $company, PayrollCalculation $calculation): Response
    {
        abort_unless(Gate::any(['payroll.edit', 'payroll.report', 'payroll.close']), 403);
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;
        $period = CarbonImmutable::parse(($month ?? now(\App\Services\MonthlyPayrollPeriod::ZONE)->format('Y-m')).'-01');
        $pensions = app(\App\Services\PensionRegime::class);
        $employees = DB::table('employees as e')
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->leftJoin('branches as branch', 'branch.id', '=', 'p.branch_id')
            ->where('e.company_id', $company->id())
            ->whereNotNull('e.employee_code')
            ->select('e.id', 'e.employee_code', 'e.date_of_birth', 'branch.name as branch')
            ->selectRaw("coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name)) as name")
            ->orderBy('name')->orderBy('e.employee_code')->get();
        $regimes = $pensions->forMonth($employees->pluck('id')->all(), $period);
        $history = DB::table('employee_pension_regimes')->whereIn('employee_id', $employees->pluck('id'))
            ->orderByDesc('effective_month')->get()->groupBy('employee_id');
        foreach ($employees as $employee) {
            $employee->pension = $pensions->resolve($regimes->get($employee->id), $employee->date_of_birth, $period);
            $employee->formula = $calculation->afpFormula($employee->pension['rate']);
            $employee->evidence = $regimes->get($employee->id)?->evidence;
            $employee->regimeHistory = $history->get($employee->id, collect());
            $employee->age = $employee->date_of_birth === null ? null
                : (int) CarbonImmutable::parse($employee->date_of_birth)->diffInYears($period->endOfMonth());
        }

        return response()->view('admin.payroll-afp-formulas', [
            'employees' => $employees,
            'month' => $period->format('Y-m'),
            'defaultFormula' => $calculation->afpFormula(),
            'back' => $month === null ? route('admin.payroll.index') : route('admin.payroll.month.show', $month),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function savePensionRegime(Request $request, OperatingCompany $company, int $employee): RedirectResponse
    {
        abort_unless(DB::table('employees')->where(['id' => $employee, 'company_id' => $company->id()])->exists(), 404);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'regime' => ['required', 'in:ordinary,retired_contributes,retired_suspended'],
            'evidence' => ['nullable', 'required_if:regime,retired_suspended', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($employee, $data, $request): void {
            DB::table('employees')->where('id', $employee)->lockForUpdate()->first();
            $key = ['employee_id' => $employee, 'effective_month' => $data['month'].'-01'];
            $table = DB::table('employee_pension_regimes');
            $before = (clone $table)->where($key)->first(['retired', 'contributes', 'evidence']);
            $actor = (int) $request->user()->getAuthIdentifier();
            $after = [
                'retired' => $data['regime'] !== 'ordinary', 'contributes' => $data['regime'] !== 'retired_suspended',
                'evidence' => $data['evidence'] ?? null,
            ];
            $table->upsert([$key + $after + ['updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]],
                ['employee_id', 'effective_month'], ['retired', 'contributes', 'evidence', 'updated_by', 'updated_at']);
            app(\App\Services\AdminAudit::class)->record($actor, 'employee', $employee, 'pension_regime_updated',
                $before === null ? null : $key + (array) $before, $key + $after);
        });

        return to_route('admin.payroll.afp-formulas', ['month' => $data['month']])->with('status', 'Régimen guardado.');
    }

    public function monthHistory(string $month, OperatingCompany $company, MonthlyPayrollPeriod $payroll): Response
    {
        abort_unless(Gate::any(['payroll.edit', 'payroll.report', 'payroll.close']), 403);
        $start = $payroll->start($month);

        return response()->view('admin.monthly-payroll-history', [
            'month' => $month,
            'monthLabel' => $start->locale('es')->isoFormat('MMMM [de] YYYY'),
            'history' => $payroll->manualHistory($company->id(), $start),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function slips(Request $request, int $run, OperatingCompany $company, PayrollSlip $slips): Response
    {
        $closed = $slips->closedRun($company->id(), $run);
        abort_if($closed === null, 404);

        $input = $request->validateWithBag('payroll_slips', [
            ...PayrollRowFilter::rules(),
            'scope' => ['required', 'in:selected,all'],
            'employees' => ['exclude_unless:scope,selected', 'required', 'array', 'min:1'],
            'employees.*' => ['integer', 'distinct', 'min:1'],
        ], ['employees.required' => 'Selecciona al menos un empleado.']);

        $pdf = $slips->render($closed, $input['scope'] === 'all', array_values(array_map('intval', $input['employees'] ?? [])),
            PayrollRowFilter::fromInput($input));
        $name = sprintf('boletas-%04d-%02d.pdf', $closed->year, $closed->month);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function show(Request $request, int $run, OperatingCompany $company, PayrollWorkbookPreview $preview, PayrollSlip $slips): Response
    {
        $record = $this->sourceWorkbook($run, $company);
        $input = $request->validate([
            'sheet' => ['nullable', 'string', 'max:31'],
            ...PayrollRowFilter::rules(),
        ]);
        $filter = PayrollRowFilter::fromInput($input);
        $page = max(1, $request->integer('page', 1));

        try {
            $data = $preview->read(
                Storage::disk('local')->path($record->storage_path),
                $input['sheet'] ?? null,
                $record->source_sheet,
                $page,
                $filter,
            );
        } catch (ReaderException) {
            abort(422, 'No se pudo abrir el archivo Excel de esta planilla.');
        }
        abort_if($data === null, 404);

        $rows = new LengthAwarePaginator($data['rows'], $data['total'], PayrollWorkbookPreview::PAGE_SIZE, $page, [
            'path' => $request->url(), 'query' => ['sheet' => $data['sheet']] + $filter->query(),
        ]);
        $period = ucfirst(CarbonImmutable::create($record->year, $record->month, 1)->settings(['locale' => 'es'])->isoFormat('MMMM YYYY'));
        $filterQuery = $filter->query();
        $showsPayroll = $data['sheet'] === ($record->source_sheet ?? $data['sheets'][0]);

        return response()->view('admin.payroll-show', [
            'run' => $run, 'record' => $record, 'period' => $period, 'sheet' => $data['sheet'],
            'sheets' => $data['sheets'], 'columns' => $data['columns'], 'rows' => $rows,
            'branches' => $data['branches'], 'branch' => $filter->branch === '' ? null : $filter->branch,
            'advanceOptions' => $data['advanceOptions'], 'advance' => $filter->advance?->value,
            'filterQuery' => $filterQuery,
            'slipRows' => ($filterQuery === [] || ($showsPayroll && $data['total'] > 0)) && $slips->closedRun($company->id(), $run)
                ? array_values(array_filter($slips->rows($run), fn (array $row): bool => $filter->matches($row['cells'])))
                : [],
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function report(
        Request $request,
        int $run,
        OperatingCompany $company,
        PayrollExcelOpeningView $openingView,
        PayrollWorkbookPreview $preview,
        GeneratedPayrollWorkbook $workbook,
    ): StreamedResponse|BinaryFileResponse {
        $record = $this->sourceWorkbook($run, $company);
        $input = $request->validate([
            ...PayrollRowFilter::rules(),
            'sheet' => ['nullable', 'string', 'max:31'],
            'vista' => ['nullable', 'in:inicio'],
        ]);
        $filter = PayrollRowFilter::fromInput($input);
        $disk = Storage::disk('local');
        if ($filter->query() !== []) {
            try {
                $data = $preview->read($disk->path($record->storage_path), $input['sheet'] ?? null, $record->source_sheet, null, $filter);
            } catch (ReaderException) {
                abort(422, 'No se pudo abrir el archivo Excel de esta planilla.');
            }
            abort_if($data === null || $data['rows'] === [], 404);
            $rows = (function () use ($data): iterable {
                yield new Row(array_map(fn (string $column): StringCell => new StringCell($column, null), $data['columns']));
                $emptyCells = array_fill(0, count($data['columns']), null);
                foreach ($data['rows'] as $row) {
                    yield new Row(array_map(fn ($value): Cell => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value),
                        array_replace($emptyCells, $row)));
                }
            })();

            return $workbook->downloadSheet($data['sheet'], sprintf('planilla-%04d-%02d-filtrada.xlsx', $record->year, $record->month), $rows);
        }

        $filename = basename(str_replace('\\', '/', (string) $record->original_filename)) ?: 'planilla.xlsx';
        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ];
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
                'periods.year', 'periods.month', 'periods.status as period_status', 'runs.run_version', 'runs.status',
            ]);

        abort_if($record === null || ! is_string($record->storage_path), 404);
        abort_unless(Storage::disk('local')->fileExists($record->storage_path), 404);

        return $record;
    }
}
