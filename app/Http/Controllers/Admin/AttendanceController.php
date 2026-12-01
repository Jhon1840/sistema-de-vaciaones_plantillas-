<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAudit;
use App\Services\MonthlyAttendanceImport;
use App\Services\OperatingCompany;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AttendanceController extends Controller
{
    private const STATUSES = [
        'present' => 'Presente',
        'absent' => 'Falta',
        'review' => 'Por revisar',
        'excused' => 'Licencia aprobada',
        'non_working' => 'Día no laborable',
    ];

    public function index(Request $request, OperatingCompany $company): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
            'q' => ['nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'integer', 'min:1'],
            'employee' => ['nullable', 'integer', 'min:1'],
        ]);
        $companyId = $company->id();
        $months = DB::table('attendance_months')->where('company_id', $companyId);
        $period = $filters['period'] ?? substr((string) ((clone $months)->max('month_start')
            ?? now(MonthlyAttendanceImport::ZONE)->subMonthNoOverflow()->format('Y-m')), 0, 7);
        $months->where('month_start', $period.'-01');
        $monthIds = (clone $months)->select('id');
        $month = (clone $months)->selectRaw('max(through_date) as through_date, sum(source_rows) as source_rows, sum(identity_warnings) as identity_warnings')
            ->havingRaw('count(*) > 0')->first();
        $rows = $details = $employee = null;
        $employeesWithEvents = 0;
        if ($month !== null) {
            $events = DB::table('attendance_events')->whereIn('attendance_month_id', $monthIds);
            $month->stored_events = (clone $events)->count();
            $employeesWithEvents = $events->distinct()->count('employee_id');
            $days = DB::table('attendance_days as d')->join('attendance_months as m', 'm.id', '=', 'd.attendance_month_id')
                ->whereIn('d.attendance_month_id', $monthIds)->whereColumn('d.work_date', '<=', 'm.through_date');
            $totals = (clone $days)->leftJoin('branches as b', 'b.id', '=', 'd.branch_id')->groupBy('d.employee_id')
                ->selectRaw("
                    d.employee_id, string_agg(distinct b.name, ', ' order by b.name) as branches,
                    count(*) filter (where d.late_minutes > 0) as late_days,
                    count(*) filter (where d.status = 'absent')
                        + (count(*) filter (where d.late_minutes > 0)) / 3 as discount_days,
                    count(*) filter (where d.status = 'absent') as absent_days,
                    sum(d.late_minutes) as late_minutes,
                    count(*) filter (where d.early_minutes > 0) as early_days,
                    count(*) filter (where d.incomplete_punches) as review_days
                ");
            if (isset($filters['branch'])) {
                $totals->havingRaw('bool_or(d.branch_id = ?)', [$filters['branch']]);
            }
            $name = "coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name))";
            $roster = DB::table('employees as e')->where('e.company_id', $companyId)
                ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')->select('e.id', 'e.employee_code')
                ->selectRaw("$name as employee_name");
            $report = (clone $roster)->joinSub($totals, 'totals', 'totals.employee_id', '=', 'e.id')->addSelect('totals.*');
            if (isset($filters['q'])) {
                $needle = '%'.addcslashes($filters['q'], '\\%_').'%';
                $report->where(fn (Builder $query) => $query->where('e.employee_code', 'ilike', $needle)->orWhereRaw("$name ilike ?", [$needle]));
            }
            $rows = $report->orderBy('employee_name')->orderBy('e.id')->paginate(25)->withQueryString();
            if (isset($filters['employee'])) {
                $employee = $roster->where('e.id', $filters['employee'])->first();
                if ($employee !== null) {
                    $details = $days->where('d.employee_id', $employee->id)->leftJoin('branches as b', 'b.id', '=', 'd.branch_id')
                        ->leftJoin('users as u', 'u.id', '=', 'd.edited_by')
                        ->orderBy('d.work_date')->get(['d.*', 'b.name as branch', 'u.name as editor']);
                }
            }
        }

        return view('admin.attendance', [
            'month' => $month, 'period' => $period, 'rows' => $rows, 'details' => $details, 'employee' => $employee,
            'employeesWithEvents' => $employeesWithEvents, 'statuses' => self::STATUSES,
            'filters' => $filters, 'branches' => DB::table('branches')->where('company_id', $companyId)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, OperatingCompany $company, MonthlyAttendanceImport $import): RedirectResponse
    {
        $companyId = $company->id();
        $input = $request->validate([
            'import_branch' => ['required', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'period' => ['required', 'date_format:Y-m'],
            'through' => ['nullable', 'date_format:Y-m-d'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'confirmed' => ['accepted'],
        ]);
        $import->import($request->file('file')->getPathname(), $companyId, (int) $request->user()->id, $input['period'], $input['through'] ?? null, (int) $input['import_branch']);

        return to_route('admin.attendance.index', ['period' => $input['period'], 'branch' => $input['import_branch']])->with('success', 'Marcaciones importadas y resumen mensual actualizado.');
    }

    public function edit(int $day, OperatingCompany $company): View
    {
        $record = $this->dayQuery($day, $company->id())
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->selectRaw("d.*, m.month_start, e.employee_code, coalesce(p.full_name, concat_ws(' ', e.first_name, e.first_surname)) as employee_name")
            ->first();
        abort_unless($record, 404);

        return view('admin.attendance-edit', ['day' => $record, 'statuses' => self::STATUSES]);
    }

    public function update(Request $request, int $day, OperatingCompany $company, AdminAudit $audit): RedirectResponse
    {
        $input = $request->validate([
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'first_in' => ['nullable', 'date_format:H:i,H:i:s'],
            'last_out' => ['nullable', 'date_format:H:i,H:i:s'],
            'late_minutes' => ['required', 'integer', 'between:0,1440'],
            'early_minutes' => ['required', 'integer', 'between:0,1440'],
        ]);
        $companyId = $company->id();
        $destination = DB::transaction(function () use ($request, $day, $companyId, $input, $audit): array {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            $record = $this->dayQuery($day, $companyId)->lock('for update of d')->first(['d.*', 'm.month_start']);
            abort_unless($record, 404);
            $worked = in_array($input['status'], ['present', 'review'], true);
            $firstIn = $worked ? $this->onDate($record->work_date, $input['first_in'] ?? null) : null;
            $lastOut = $worked ? $this->onDate($record->work_date, $input['last_out'] ?? null) : null;
            if ($firstIn !== null && $lastOut !== null && $lastOut < $firstIn) {
                throw ValidationException::withMessages(['last_out' => 'La última salida debe ser igual o posterior a la primera entrada.']);
            }
            $after = [
                'status' => $input['status'],
                'actual_first_in' => $firstIn,
                'actual_last_out' => $lastOut,
                'late_minutes' => $worked ? (int) $input['late_minutes'] : 0,
                'early_minutes' => $worked ? (int) $input['early_minutes'] : 0,
                'incomplete_punches' => $input['status'] === 'review',
            ];
            $before = array_replace($after, array_intersect_key((array) $record, $after));
            if ($before !== $after) {
                $actorId = (int) $request->user()->id;
                DB::table('attendance_days')->where('id', $day)->update([
                    ...$after, 'edited_by' => $actorId, 'edited_at' => now('UTC'),
                ]);
                $audit->record($actorId, 'attendance_day', $day, 'edited', $before, $after);
            }

            return ['period' => substr($record->month_start, 0, 7), 'employee' => $record->employee_id];
        });

        return redirect(route('admin.attendance.index', $destination).'#attendance-detail')
            ->with('success', 'Asistencia actualizada.');
    }

    private function dayQuery(int $day, int $companyId): Builder
    {
        return DB::table('attendance_days as d')
            ->join('attendance_months as m', 'm.id', '=', 'd.attendance_month_id')
            ->join('employees as e', 'e.id', '=', 'd.employee_id')
            ->where('d.id', $day)->whereColumn('d.work_date', '<=', 'm.through_date')
            ->where('m.company_id', $companyId)->where('e.company_id', $companyId);
    }

    private function onDate(string $date, ?string $time): ?string
    {
        return $time === null ? null : $date.' '.$time.(strlen($time) === 5 ? ':00' : '');
    }
}
