<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\GeneratedPayrollWorkbook;
use App\Services\MinistryPayrollReport;
use App\Services\OperatingCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MinistryPayrollReportController extends Controller
{
    public function __construct(
        private MinistryPayrollReport $reports,
        private OperatingCompany $company,
        private GeneratedPayrollWorkbook $workbook,
    ) {}

    public function show(string $month): Response
    {
        return response()->view('admin.ministry-payroll-report', [
            'month' => $month,
            ...$this->reports->report($this->company->id(), $month),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function download(Request $request, string $month, string $format): BinaryFileResponse|StreamedResponse
    {
        $report = $this->reports->report($this->company->id(), $month);
        abort_unless($request->query('version') === $report['revision'], 409, 'El informe cambió. Vuelve a abrir la vista previa.');
        $filename = "planilla-ministerio-{$month}";

        if ($format === 'revision') {
            return $this->workbook->downloadSheet('Validación', "{$filename}-validacion.xlsx",
                $this->excelRows($this->reports->reviewRows($report)));
        }

        $isDraft = $report['validation'] === null;
        if ($format === 'csv') {
            abort_if($isDraft, 409, 'La planilla todavía tiene datos pendientes de validación.');

            return response()->streamDownload(function () use ($report): void {
                $output = fopen('php://output', 'wb');
                foreach ($this->reports->exportRows($report, false) as $row) {
                    fputcsv($output, $row, ',', '"', '', "\r\n");
                }
                fclose($output);
            }, "{$filename}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        return $this->workbook->downloadSheet(
            'MINISTERIO DE TRABAJO-MENSUAL',
            $filename.($isDraft ? '-borrador' : '').'.xlsx',
            $this->excelRows($this->reports->exportRows($report, true)),
            $isDraft ? ['Control del borrador' => $this->excelRows($this->controlRows($report['rows']))] : [],
        );
    }

    public function store(Request $request, string $month): RedirectResponse
    {
        $input = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'template' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'review' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'hours_reference' => ['required', 'string', 'max:250'],
            'contributions_reference' => ['required', 'string', 'max:250'],
            'discounts_reference' => ['required', 'string', 'max:250'],
            'confirmed' => ['accepted'],
        ]);
        $this->reports->validate($this->company->id(), $month, (int) $request->user()->getAuthIdentifier(),
            $input['version'], $input['template']->getPathname(), $input['review']->getPathname(), [
                'hours' => $input['hours_reference'],
                'contributions' => $input['contributions_reference'],
                'discounts' => $input['discounts_reference'],
            ]);

        return to_route('admin.payroll.ministry.show', $month)->with('status', 'Informe validado.');
    }

    private function excelRows(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            yield new Row(array_map(
                fn ($value) => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value),
                $row,
            ));
        }
    }

    private function controlRows(array $rows): iterable
    {
        yield ['Documento', 'Pendientes', 'Sucursal en nómina', 'Anticipo en nómina', 'Faltas en nómina', 'Otros descuentos en nómina'];
        foreach ($rows as $row) {
            yield [$row['cells']['document'], implode(' · ', $row['pending']), $row['branch_in_payroll'],
                $row['advance'], $row['absence'], $row['other_in_payroll']];
        }
    }
}
