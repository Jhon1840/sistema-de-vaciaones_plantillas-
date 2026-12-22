<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\EmployeeDirectory;
use App\Services\OperatingCompany;
use App\Services\VacationReport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class VacationReportController extends Controller
{
    public function __construct(private OperatingCompany $company, private VacationReport $report) {}

    public function index(Request $request, EmployeeDirectory $directory): Response
    {
        $filters = $request->hasAny(['employee', 'from', 'to']) ? $this->filters($request) : [];

        return response()->view('admin.leave.vacation-report', [
            'filters' => $filters,
            'employee' => $filters ? $directory->optionLabel($this->company->id(), $filters['employee']) : null,
            'headers' => VacationReport::HEADERS,
            'rows' => $filters ? $this->report->rows(...$filters) : [],
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function download(Request $request, EmployeeDirectory $directory): StreamedResponse
    {
        $filters = $this->filters($request);
        $employee = $directory->optionLabel($this->company->id(), $filters['employee']);
        $rows = $this->report->rows(...$filters);

        return response()->streamDownload(function () use ($filters, $employee, $rows): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            try {
                $writer->getCurrentSheet()->setName('Vacaciones');
                $writer->addRow(Row::fromValues([$employee, $filters['from'], $filters['to']]));
                $writer->addRow(Row::fromValues(VacationReport::HEADERS));
                foreach ($rows as $row) {
                    $writer->addRow(Row::fromValues($row));
                }
            } finally {
                $writer->close();
            }
        }, "vacaciones-{$filters['employee']}-{$filters['from']}-{$filters['to']}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array{employee: int, from: string, to: string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'employee' => ['bail', 'required', 'integer', Rule::exists('employees', 'id')->where('company_id', $this->company->id())],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return ['employee' => (int) $data['employee'], 'from' => $data['from'], 'to' => $data['to']];
    }
}
