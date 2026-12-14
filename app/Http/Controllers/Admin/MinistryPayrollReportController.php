<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MinistryPayrollReport;
use App\Services\MinistryPayrollWorkbook;
use App\Services\OperatingCompany;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MinistryPayrollReportController extends Controller
{
    public function __construct(
        private MinistryPayrollReport $reports,
        private OperatingCompany $company,
        private MinistryPayrollWorkbook $workbook,
    ) {}

    public function show(string $month): Response
    {
        return response()->view('admin.ministry-payroll-report', [
            'month' => $month,
            ...$this->reports->report($this->company->id(), $month),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function download(Request $request, string $month): BinaryFileResponse
    {
        $report = $this->reports->report($this->company->id(), $month);
        abort_unless($request->query('version') === $report['revision'], 409, 'El informe cambió. Vuelve a abrir la vista previa.');

        return $this->workbook->download("planilla-ministerio-{$month}.xlsx", $this->reports->exportRows($report));
    }
}
