<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OperatingCompany;
use App\Services\VacationMovements;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class VacationHistoryController extends Controller
{
    public function __invoke(Request $request, OperatingCompany $company): View
    {
        $companyId = $company->id();
        $filters = $request->validate([
            'employee' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('company_id', $companyId)],
            'branch' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        $employeeName = "coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name))";
        $employees = DB::table('employees as e')->where('e.company_id', $companyId)
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id');
        $requests = (clone $employees)->join('leave_requests as r', 'r.employee_id', '=', 'e.id')
            ->join('leave_request_types as t', 't.id', '=', 'r.request_type_id')
            ->where('t.company_id', $companyId)->where('t.code', 'vacation');
        $movements = (clone $employees)->joinSub(VacationMovements::query(), 'v', 'v.employee_id', '=', 'e.id')
            ->leftJoin('leave_requests as r', fn ($join) => $join->on('r.id', '=', 'v.request_id')->on('r.employee_id', '=', 'e.id'));
        $this->joinBranch($requests, $companyId, 'r.start_date');
        $this->joinBranch($movements, $companyId, 'v.entry_date');

        foreach ([$requests, $movements] as $query) {
            if (isset($filters['employee'])) {
                $query->where('e.id', $filters['employee']);
            }
            if (isset($filters['branch'])) {
                $query->where('b.id', $filters['branch']);
            }
        }
        if (isset($filters['from'])) {
            $requests->where('r.end_date', '>=', $filters['from']);
            $movements->where('v.entry_date', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $requests->where('r.start_date', '<=', $filters['to']);
            $movements->where('v.entry_date', '<=', $filters['to']);
        }

        return view('admin.leave.vacation-history', [
            'filters' => $filters,
            'balance' => isset($filters['employee'])
                ? DB::table('vacation_ledger')->where('employee_id', $filters['employee'])->sum('delta_days')
                : null,
            'requests' => $requests->select([
                'r.id', 'r.request_no', 'r.state', 'r.start_date', 'r.end_date', 'r.requested_days', 'r.decided_at',
            ])->selectRaw("coalesce(r.employee_name, $employeeName) as employee_name")
                ->selectRaw('coalesce(r.branch_name, b.name) as branch_name, r.calendar_summary is not null as has_detail')
                ->orderByDesc('r.start_date')->orderByDesc('r.id')->paginate(20, pageName: 'requests_page')->withQueryString(),
            'movements' => $movements->select([
                'v.entry_date', 'v.entry_type', 'v.delta_days', 'v.actor_name', 'v.note', 'r.request_no',
            ])->selectRaw("coalesce(r.employee_name, $employeeName) as employee_name")
                ->selectRaw('coalesce(r.branch_name, b.name) as branch_name')
                ->orderByDesc('v.entry_date')->orderByDesc('v.id')->paginate(20, pageName: 'movements_page')->withQueryString(),
        ]);
    }

    private function joinBranch(Builder $query, int $companyId, string $dateColumn): void
    {
        $assignment = DB::table('employee_assignments as a')->select('a.branch_id')
            ->whereColumn('a.employee_id', 'e.id')->whereColumn('a.valid_from', '<=', $dateColumn)
            ->where(fn (Builder $q) => $q->whereNull('a.valid_to')->orWhereColumn('a.valid_to', '>=', $dateColumn))
            ->orderByDesc('a.valid_from')->orderByDesc('a.id')->limit(1);

        $query->leftJoinLateral($assignment, 'assignment')->leftJoin('branches as b', fn ($join) => $join
            ->whereRaw('b.id = coalesce(r.branch_id, assignment.branch_id, p.branch_id)')->where('b.company_id', $companyId));
    }
}
