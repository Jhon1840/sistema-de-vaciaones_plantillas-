<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MonthlyPayrollPeriod;
use App\Services\MonthlyPayrollUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MonthlyPayrollController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/MonthlyPayroll', [
            'companies' => DB::table('companies')->where('active', true)->orderBy('legal_name')->get(['id', 'legal_name']),
            'branches' => DB::table('branches')->orderBy('name')->get(['id', 'company_id', 'name']),
            'runs' => DB::table('payroll_runs as runs')
                ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
                ->join('companies', 'companies.id', '=', 'periods.company_id')
                ->orderByDesc('periods.year')->orderByDesc('periods.month')->orderByDesc('runs.run_version')
                ->get([
                    'runs.id', 'runs.period_id', 'runs.run_version', 'runs.status', 'periods.status as period_status',
                    'periods.year', 'periods.month', 'periods.company_id', 'companies.legal_name',
                ]),
        ]);
    }

    public function store(Request $request, MonthlyPayrollUpload $upload): RedirectResponse
    {
        $input = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('active', true)],
            'period' => ['required', 'date_format:Y-m'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ], [
            'company_id.*' => 'Seleccione una empresa activa.',
            'period.*' => 'Seleccione un mes válido.',
            'file.*' => 'Seleccione un archivo XLSX de hasta 10 MB.',
        ]);

        $upload->import($request->file('file'), (int) $input['company_id'], (int) $request->user()->getAuthIdentifier(), $input['period']);

        return to_route('admin.payroll.index')->with('success', 'La planilla mensual se importó correctamente.');
    }

    public function close(Request $request, int $period, MonthlyPayrollPeriod $payroll): RedirectResponse
    {
        $input = $request->validate(['run_id' => ['required', 'integer', 'min:1']], [
            'run_id.*' => 'Seleccione una versión válida para cerrar el período.',
        ]);
        $payroll->close($period, (int) $input['run_id'], (int) $request->user()->getAuthIdentifier());

        return to_route('admin.payroll.index')->with('success', 'El período se cerró correctamente.');
    }

    public function report(Request $request, int $run): StreamedResponse
    {
        $input = $request->validate(['branch' => ['sometimes', 'integer', 'min:1']], [
            'branch.*' => 'Seleccione una sucursal válida.',
        ]);
        $record = DB::table('payroll_runs as runs')
            ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
            ->where('runs.id', $run)->first(['runs.run_version', 'periods.year', 'periods.month']);
        abort_unless($record, 404);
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
