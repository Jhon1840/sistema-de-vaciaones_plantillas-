<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OperatingCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class LeaveReportController extends Controller
{
    private const EMPLOYEE_NAME = "coalesce(r.employee_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name))";

    public function __construct(private OperatingCompany $company) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $company = $this->company->id();
        $rows = $this->rows($company, $filters)->paginate(100)->appends($filters);
        $rows->through($this->format(...));

        return response()->view('admin.leave.report', [
            'filters' => $filters,
            'rows' => $rows,
            'groups' => $rows->getCollection()
                ->groupBy(fn (stdClass $row) => $row->branch_id.':'.$row->branch_name)
                ->map(fn ($branchRows) => [
                    'name' => $branchRows->first()->branch_name,
                    'areas' => $branchRows->groupBy(['area_name', 'employee_id']),
                ]),
            'branches' => DB::table('branches')->where('company_id', $company)->orderBy('name')->pluck('name', 'id'),
            'areas' => $this->requests($company)->whereNotNull('r.area_name')
                ->distinct()->orderBy('r.area_name')->get(['r.branch_id', 'r.area_name'])
                ->groupBy('area_name'),
            'types' => DB::table('leave_request_types')->where('company_id', $company)->orderBy('name')->pluck('name', 'id'),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function download(Request $request): BinaryFileResponse
    {
        $filters = $this->filters($request);
        $rows = $this->rows($this->company->id(), $filters);
        $path = tempnam(sys_get_temp_dir(), 'leave-report-');
        if ($path === false) {
            throw new RuntimeException('No se pudo crear el archivo del reporte.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            try {
                $writer->getCurrentSheet()->setName('Licencias');
                $writer->addRow(Row::fromValues([
                    'Sucursal', 'Área', 'Empleado', 'N.º de solicitud', 'Fecha de solicitud',
                    'Concepto', 'Fecha de ausencia', 'Tiempo', 'Observaciones', 'Estado',
                ]));
                foreach ($rows->lazy(1000) as $record) {
                    $record = $this->format($record);
                    $writer->addRow(Row::fromValues([
                        $record->branch_name, $record->area_name, $record->employee_name, $record->request_no,
                        $record->submitted_date, $record->type_name, $record->absence_date, $record->duration,
                        $record->applicant_comment, __('workforce.leave_states.'.$record->state),
                    ]));
                }
            } finally {
                $writer->close();
            }
        } catch (Throwable $exception) {
            unlink($path);
            throw $exception;
        }

        return response()->download($path, "licencias-{$filters['from']}-{$filters['to']}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function filters(Request $request): array
    {
        $now = CarbonImmutable::now('America/La_Paz');
        $input = array_filter($request->query(), fn ($value) => $value !== null && $value !== '');
        $input += [
            'from' => $now->startOfMonth()->toDateString(),
            'to' => $now->endOfMonth()->toDateString(),
            'state' => 'approved',
        ];

        return Validator::make($input, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch' => ['nullable', 'integer', 'min:1'],
            'area' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'integer', 'min:1'],
            'state' => ['required', Rule::in(['all', ...array_keys(__('workforce.leave_states'))])],
            'q' => ['nullable', 'string', 'max:100'],
        ], [], ['from' => 'fecha desde', 'to' => 'fecha hasta'])->validate();
    }

    private function requests(int $company): Builder
    {
        return DB::table('leave_requests as r')
            ->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->join('leave_request_types as t', 't.id', '=', 'r.request_type_id')
            ->where('e.company_id', $company)
            ->where('t.company_id', $company);
    }

    private function rows(int $company, array $filters): Builder
    {
        $query = $this->requests($company)
            ->join('leave_request_days as d', 'd.request_id', '=', 'r.id')
            ->leftJoin('branches as b', fn ($join) => $join->on('b.id', '=', 'r.branch_id')->where('b.company_id', $company))
            ->whereBetween('d.work_date', [$filters['from'], $filters['to']])
            ->where('d.portion', '!=', 'excluded');

        foreach (['branch' => 'r.branch_id', 'area' => 'r.area_name', 'type' => 'r.request_type_id'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if ($filters['state'] !== 'all') {
            $query->where('r.state', $filters['state']);
        }

        if (isset($filters['q'])) {
            $needle = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn (Builder $search) => $search
                ->whereRaw(self::EMPLOYEE_NAME.' ilike ?', [$needle])
                ->orWhere('r.request_no', 'ilike', $needle));
        }

        return $query->select([
            'r.id', 'r.branch_id', 'r.employee_id', 'r.request_no', 'r.submitted_at', 'r.start_date', 'r.end_date', 'r.start_time',
            'r.end_time', 'r.applicant_comment', 'r.state', 't.name as type_name', 't.code as type_code',
            'd.work_date', 'd.charge_days',
        ])->selectRaw('r.calendar_summary is not null as has_detail')
            ->selectRaw(self::EMPLOYEE_NAME.' as employee_name')
            ->selectRaw("coalesce(r.branch_name, b.name, 'Sin sucursal') as branch_name")
            ->selectRaw("coalesce(r.area_name, 'Sin área') as area_name")
            ->orderBy('branch_name')->orderBy('r.branch_id')->orderBy('area_name')->orderBy('employee_name')->orderBy('r.employee_id')
            ->orderBy('d.work_date')->orderBy('r.id')->orderBy('d.id');
    }

    private function format(stdClass $record): stdClass
    {
        $record->absence_date = CarbonImmutable::parse($record->work_date)->format('d/m/Y');
        $record->submitted_date = $record->submitted_at === null
            ? null
            : CarbonImmutable::parse($record->submitted_at)->format('d/m/Y');

        $record->duration = rtrim(rtrim(number_format((float) $record->charge_days, 2, '.', ''), '0'), '.').' D';
        if ($record->type_code === 'permission' && $record->start_date === $record->end_date
            && $record->start_time && $record->end_time && $record->end_time > $record->start_time) {
            $minutes = (int) CarbonImmutable::parse($record->work_date.' '.$record->start_time)
                ->diffInMinutes(CarbonImmutable::parse($record->work_date.' '.$record->end_time));
            $hours = intdiv($minutes, 60);
            $remainder = $minutes % 60;
            $record->duration = implode(' ', array_filter([
                $hours ? "{$hours} H" : null,
                $remainder ? "{$remainder} min" : null,
            ]));
        }

        return $record;
    }
}
