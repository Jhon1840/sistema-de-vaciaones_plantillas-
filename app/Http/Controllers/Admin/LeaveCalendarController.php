<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OperatingCompany;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LeaveCalendarController extends Controller
{
    public function __invoke(Request $request, OperatingCompany $company): View
    {
        $companyId = $company->id();
        $types = DB::table('leave_request_types')->where('company_id', $companyId)
            ->orderBy('name')->get(['id', 'name', 'code']);
        $reasons = DB::table('leave_reasons as reason')->join('leave_request_types as t', 't.id', '=', 'reason.request_type_id')
            ->where('t.company_id', $companyId)->orderBy('t.name')->orderBy('reason.name')
            ->select('reason.id')->selectRaw("concat(t.name, ' · ', reason.name) as label")
            ->pluck('label', 'id');

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'area' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'type' => ['nullable', Rule::in(['all', ...$types->pluck('id')->all()])],
            'reason' => ['nullable', 'integer', Rule::in($reasons->keys()->all())],
        ]);

        $today = CarbonImmutable::now('America/La_Paz');
        $month = isset($filters['month'])
            ? CarbonImmutable::parse($filters['month'].'-01', $today->timezone)
            : $today->startOfMonth();
        $month->locale('es');
        $filters['type'] ??= $types->firstWhere('code', 'vacation')->id ?? 'all';
        $first = $month->startOfWeek(CarbonImmutable::SUNDAY);
        $last = $month->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)->startOfDay();

        $approved = DB::table('leave_requests as r')->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->join('leave_request_types as t', 't.id', '=', 'r.request_type_id')
            ->where('e.company_id', $companyId)->where('t.company_id', $companyId)->where('r.state', 'approved');
        $recordedAreas = (clone $approved)->whereNotNull('r.area_name')->where('r.area_name', '<>', '')
            ->distinct()->pluck('r.area_name');
        $areas = DB::table('areas as a')->join('departments as d', 'd.id', '=', 'a.department_id')
            ->where('d.company_id', $companyId)->pluck('a.name')->merge($recordedAreas)->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->mapWithKeys(fn (string $name): array => [$name => $name]);
        $entries = $approved->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->leftJoin('leave_reasons as reason', fn ($join) => $join
                ->on('reason.id', '=', 'r.reason_id')->on('reason.request_type_id', '=', 't.id'))
            ->where('r.start_date', '<=', $last->toDateString())->where('r.end_date', '>=', $first->toDateString());

        foreach (['area' => 'r.area_name', 'type' => 'r.request_type_id', 'reason' => 'r.reason_id'] as $filter => $column) {
            if (isset($filters[$filter]) && ! ($filter === 'type' && $filters[$filter] === 'all')) {
                $entries->where($column, $filters[$filter]);
            }
        }
        if (isset($filters['branch'])) {
            $entries->whereRaw('coalesce(r.branch_id, p.branch_id) = ?', [$filters['branch']]);
        }

        $records = $entries->select([
            'r.id', 'r.start_date', 'r.end_date', 't.code as type_code', 't.name as type_name', 'reason.name as reason_name',
        ])->selectRaw("coalesce(r.employee_name, p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name)) as employee_name")
            ->selectRaw('r.calendar_summary is not null as has_detail')->orderBy('employee_name')->orderBy('r.id')->get();

        $events = [];
        foreach ($records as $record) {
            $start = max($record->start_date, $first->toDateString());
            $end = min($record->end_date, $last->toDateString());
            for ($day = CarbonImmutable::parse($start, $today->timezone); $day->toDateString() <= $end; $day = $day->addDay()) {
                $events[$day->toDateString()][] = $record;
            }
        }

        $days = [];
        for ($day = $first; $day <= $last; $day = $day->addDay()) {
            $days[] = $day;
        }

        $branches = DB::table('branches')->where('company_id', $companyId)->orderBy('name')->pluck('name', 'id');
        $branch = $filters['branch'] ?? null;
        $holidayRows = DB::table('non_working_days')->where('company_id', $companyId)
            ->whereBetween('calendar_date', [$first->toDateString(), $last->toDateString()])
            ->when($branch !== null, fn ($query) => $query->where(fn ($scope) => $scope
                ->whereNull('branch_id')->orWhere('branch_id', $branch)))
            ->orderBy('calendar_date')->orderBy('label')->get(['calendar_date', 'label', 'branch_id']);

        $holidays = [];
        foreach ($holidayRows->groupBy(['calendar_date', 'label']) as $date => $labels) {
            foreach ($labels as $label => $rows) {
                $holidayBranches = $branches->only($rows->pluck('branch_id')->filter()->all());
                $holidays[$date][] = [
                    'label' => $label,
                    'branches' => $branch === null && ! $rows->containsStrict('branch_id', null) && $holidayBranches->count() < $branches->count()
                        ? $holidayBranches->implode(', ')
                        : null,
                ];
            }
        }

        return view('admin.leave.calendar', [
            'month' => $month,
            'today' => $today,
            'weeks' => array_chunk($days, 7),
            'events' => $events,
            'holidays' => $holidays,
            'filters' => $filters,
            'areas' => $areas,
            'branches' => $branches,
            'types' => ['all' => 'Todos los tipos'] + $types->pluck('name', 'id')->all(),
            'reasons' => $reasons,
        ]);
    }
}
