<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollUpload;
use App\Services\OperatingCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MonthlyPayrollController extends Controller
{
    public function index(OperatingCompany $company): Response
    {
        $companyId = $company->id();

        return Inertia::render('admin/MonthlyPayroll', [
            'branches' => DB::table('branches')->where('company_id', $companyId)->orderBy('name')->get(['id', 'company_id', 'name']),
            'runs' => DB::table('payroll_runs as runs')
                ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
                ->where('periods.company_id', $companyId)
                ->orderByDesc('periods.year')->orderByDesc('periods.month')->orderByDesc('runs.run_version')
                ->get([
                    'runs.id', 'runs.period_id', 'runs.run_version', 'runs.status', 'periods.status as period_status',
                    'periods.year', 'periods.month',
                ]),
        ]);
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

    public function report(Request $request, int $run, OperatingCompany $company): StreamedResponse
    {
        $companyId = $company->id();
        $record = DB::table('payroll_runs as runs')
            ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
            ->where('runs.id', $run)->where('periods.company_id', $companyId)
            ->first(['runs.run_version', 'periods.year', 'periods.month']);
        abort_unless($record, 404);

        $input = $request->validate(['branch' => [
            'sometimes', 'integer', 'min:1', Rule::exists('branches', 'id')->where('company_id', $companyId),
        ]], [
            'branch.*' => 'Seleccione una sucursal válida.',
        ]);
        $filename = sprintf('planilla-%04d-%02d-v%d.csv', $record->year, $record->month, $record->run_version);
        $rows = DB::table('payroll_items')->where('run_id', $run)->orderBy('id');
        if (isset($input['branch'])) {
            $rows->where('snapshot_json->branch_id', (string) $input['branch']);
        }

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Sucursal', 'C.I.', 'Apellidos y nombres', 'Fecha de ingreso', 'Haber básico', 'Total ganado', 'Total descuentos', 'Líquido pagable'], ',', '"', '');
            foreach ($rows->cursor() as $item) {
                $snapshot = json_decode($item->snapshot_json, true, flags: JSON_THROW_ON_ERROR);
                fputcsv($output, [
                    $this->csvText((string) ($snapshot['branch'] ?? '')),
                    $this->csvText((string) ($snapshot['identity_document'] ?? '')),
                    $this->csvText((string) ($snapshot['full_name'] ?? '')),
                    $snapshot['hire_date'] ?? '',
                    $item->historical_haber_basico,
                    $item->historical_total_ganado,
                    $item->historical_total_descuentos,
                    $item->historical_liquido_pagable,
                ], ',', '"', '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function csvText(string $text): string
    {
        return preg_match('/^\s*[=+\-@]|^[\t\r\n]/u', $text) ? "'".$text : $text;
    }
}
