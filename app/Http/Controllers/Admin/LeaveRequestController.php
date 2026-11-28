<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAccess;
use App\Services\AdminAudit;
use App\Services\LeaveCalendar;
use App\Services\OperatingCompany;
use App\Services\VacationSlip;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

final class LeaveRequestController extends Controller
{
    private const ZONE = 'America/La_Paz';

    public function __construct(private OperatingCompany $company, private LeaveCalendar $calendar, private AdminAudit $audit) {}

    public function index(Request $request): View
    {
        $company = $this->company->id();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'branch' => ['nullable', 'integer'],
            'type' => ['nullable', 'integer'], 'state' => ['nullable', Rule::in(['requested', 'approved', 'denied', 'cancelled'])],
        ]);
        $query = $this->requests($company)->leftJoin('leave_reasons as reason', 'reason.id', '=', 'r.reason_id');
        foreach (['branch' => 'r.branch_id', 'type' => 'r.request_type_id', 'state' => 'r.state'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }
        if (isset($filters['q'])) {
            $needle = $this->needle($filters['q']);
            $query->where(fn (Builder $q) => $q->where('r.employee_name', 'ilike', $needle)
                ->orWhere('e.employee_code', 'ilike', $needle)->orWhere('r.request_no', 'ilike', $needle));
        }

        return view('admin.leave.index', [
            'requests' => $query->orderByDesc('r.id')->paginate(20, [
                'r.id', 'r.request_no', 'r.employee_name', 'r.branch_name', 't.name as type_name', 't.code as type_code', 'reason.name as reason_name', 'r.state', 'r.submitted_at', 'r.requested_days',
            ])->withQueryString(),
            'branches' => DB::table('branches')->where('company_id', $company)->orderBy('name')->get(['id', 'name']),
            'types' => $this->types($company), 'filters' => $filters,
            'canCreate' => $request->user()->can('leave.create') && $this->isTalentHuman($request->user()->id),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->isTalentHuman($request->user()->id), 403);

        return view('admin.leave.create', [
            'types' => $this->types($this->company->id()),
            'approverName' => $request->user()->name,
            'today' => now(self::ZONE)->toDateString(),
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless($this->isTalentHuman($request->user()->id), 403);
        $input = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $query = $this->employeeQuery($this->company->id());
        if (isset($input['q'])) {
            $needle = $this->needle($input['q']);
            $query->where(fn (Builder $q) => $q->whereRaw("coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name)) ilike ?", [$needle])->orWhere('e.employee_code', 'ilike', $needle));
        }

        return response()->json($query->orderBy('name')->orderBy('e.id')->limit(30)->get()->map(fn (object $employee) => [
            'id' => $employee->id, 'name' => $employee->name, 'code' => $employee->code,
            'position' => $employee->position, 'area' => $employee->area, 'branch' => $employee->branch,
        ]));
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless($this->isTalentHuman($request->user()->id), 403);
        $input = $request->validate($this->rangeRules());
        $company = $this->company->id();
        $employee = $this->employee($company, (int) $input['employee_id']);

        return response()->json($this->summary($company, $employee, $input));
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user()->id;
        abort_unless($this->isTalentHuman($actor), 403);
        $input = $request->validate([...$this->rangeRules(),
            'request_type_id' => ['required', 'integer', 'min:1'], 'reason_id' => ['required', 'integer', 'min:1'],
            'approver_user_id' => ['prohibited'],
            'start_time' => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:start_time', 'date_format:H:i'],
            'applicant_comment' => ['nullable', 'string', 'max:2000'],
            'request_no' => ['prohibited'], 'submitted_at' => ['prohibited'], 'state' => ['prohibited'],
        ]);
        if ($input['start_date'] === $input['end_date'] && isset($input['start_time'], $input['end_time']) && $input['end_time'] <= $input['start_time']) {
            throw ValidationException::withMessages(['end_time' => 'La hora final debe ser posterior a la hora inicial.']);
        }
        $company = $this->company->id();
        $id = DB::transaction(function () use ($input, $company, $actor): int {
            $employee = $this->employee($company, (int) $input['employee_id']);
            $employeeId = $employee->id;
            $type = DB::table('leave_request_types')->where('company_id', $company)->where('id', $input['request_type_id'])->first();
            if (! $type || ! DB::table('leave_reasons')->where('request_type_id', $type->id)->where('id', $input['reason_id'])->where('active', true)->exists()) {
                throw ValidationException::withMessages(['reason_id' => 'Seleccione un subtipo válido para esta solicitud.']);
            }
            $summary = $this->summary($company, $employee, $input);
            if ($type->code === 'vacation') {
                $this->lockVacationBalance($employeeId);
            }
            $now = now(self::ZONE);
            $id = DB::table('leave_requests')->insertGetId([
                'request_no' => 'SOL-'.Str::ulid(), 'submitted_by_user_id' => $actor,
                'submitted_at' => $now->toDateTimeString(), 'created_at' => $now->toDateTimeString(), 'updated_at' => $now->toDateTimeString(),
                'employee_id' => $employeeId, 'employee_name' => $employee->name, 'position_name' => $employee->position,
                'area_name' => $employee->area, 'branch_id' => $employee->branch_id, 'branch_name' => $employee->branch,
                'request_type_id' => $type->id, 'reason_id' => $input['reason_id'], 'approver_user_id' => $actor,
                'start_date' => $input['start_date'], 'end_date' => $input['end_date'], 'start_time' => $input['start_time'] ?? null, 'end_time' => $input['end_time'] ?? null,
                'applicant_comment' => $input['applicant_comment'] ?? null, 'state' => 'approved', 'decided_at' => $now->toDateTimeString(),
                'requested_days' => $summary['total'], 'calendar_summary' => json_encode($summary, JSON_THROW_ON_ERROR),
            ]);
            DB::table('leave_request_days')->insert(array_map(fn (array $day) => [
                'request_id' => $id, 'work_date' => $day['date'], 'portion' => $day['portion'], 'charge_days' => $day['charge'],
            ], array_values(array_filter($summary['days'], fn (array $day) => $day['portion'] !== 'excluded'))));
            if ($type->code === 'vacation') {
                $this->chargeVacation($id, $employeeId, $summary['total'], $actor, $now);
            }
            $this->audit->record($actor, 'leave_request', $id, 'submitted', null, ['state' => 'approved', 'approver_user_id' => $actor]);

            return (int) $id;
        });

        return to_route('admin.leave.show', $id)->with('success', 'Solicitud registrada y aprobada.');
    }

    public function show(Request $request, int $id): View
    {
        $record = $this->requests($this->company->id())
            ->leftJoin('leave_reasons as reason', 'reason.id', '=', 'r.reason_id')
            ->leftJoin('users as approver', 'approver.id', '=', 'r.approver_user_id')
            ->where('r.id', $id)->first([
                'r.id', 'r.request_no', 'r.employee_name', 'r.position_name', 'r.area_name', 'r.branch_name',
                'r.approver_user_id', 'r.state', 'r.submitted_at', 'r.requested_days', 'r.start_date', 'r.end_date',
                'r.start_time', 'r.end_time', 'r.applicant_comment', 'r.approver_comment', 'r.calendar_summary',
                't.name as type_name', 't.code as type_code', 'reason.name as reason_name', 'approver.name as approver_name',
            ]);
        abort_unless($record !== null, 404);
        $summary = json_decode($record->calendar_summary, true, flags: JSON_THROW_ON_ERROR);
        $allowed = $this->canDecide($request, $record);
        unset($record->calendar_summary, $record->approver_user_id);

        return view('admin.leave.show', [
            'request' => [...(array) $record,
                'days' => $summary['days'], 'missing_years' => $summary['missing_years']],
            'canDecide' => $record->state === 'requested' && $allowed,
            'canCancel' => $record->state === 'approved' && $allowed,
        ]);
    }

    public function vacationSlip(Request $request, int $id, VacationSlip $slip): Response
    {
        $record = $this->requests($this->company->id())
            ->join('companies as company', 'company.id', '=', 'e.company_id')
            ->where('r.id', $id)->where('r.state', 'approved')->where('t.code', 'vacation')
            ->first([
                'r.id', 'r.request_no', 'r.employee_id', 'r.employee_name', 'r.position_name', 'r.area_name', 'r.branch_name',
                'r.submitted_at', 'r.decided_at', 'r.start_date', 'r.end_date', 'r.requested_days', 'r.applicant_comment',
                'e.employee_code', 'e.hire_date', 'e.seniority_date',
                'company.code as company_code', 'company.legal_name as company_name',
            ]);
        abort_if($record === null, 404);

        return response($slip->render($record, $request->user()->name), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', "boleta-vacacion-{$id}.pdf"),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'state' => ['required', Rule::in(['approved', 'denied'])],
            'approver_comment' => ['nullable', 'prohibited_if:state,denied', 'string', 'max:2000'],
        ]);
        $company = $this->company->id();
        DB::transaction(function () use ($request, $id, $input, $company): void {
            $record = $this->requests($company)->where('r.id', $id)->lock('for update of r')
                ->first(['r.*', 't.code as type_code']);
            abort_unless($record !== null, 404);
            abort_unless($this->canDecide($request, $record), 403);
            if ($record->state !== 'requested') {
                throw ValidationException::withMessages(['state' => 'Esta solicitud ya fue resuelta.']);
            }
            $now = now(self::ZONE);
            if ($input['state'] === 'approved' && $record->type_code === 'vacation') {
                $this->lockVacationBalance($record->employee_id);
                $this->chargeVacation($id, $record->employee_id, $record->requested_days, $request->user()->id, $now);
            }
            DB::table('leave_requests')->where('id', $id)->update([
                'state' => $input['state'], 'approver_comment' => $input['approver_comment'] ?? null,
                'decided_at' => $now->toDateTimeString(), 'updated_at' => $now->toDateTimeString(),
            ]);
            $this->audit->record($request->user()->id, 'leave_request', $id, 'decided', ['state' => 'requested'], ['state' => $input['state']]);
        });

        return to_route('admin.leave.show', $id)->with('success', 'Solicitud resuelta.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $company = $this->company->id();
        DB::transaction(function () use ($request, $id, $company): void {
            $record = $this->requests($company)->where('r.id', $id)->lock('for update of r')->first(['r.*', 't.code as type_code']);
            abort_unless($record !== null, 404);
            abort_unless($this->canDecide($request, $record), 403);
            if ($record->state !== 'approved') {
                throw ValidationException::withMessages(['state' => 'Solo se pueden cancelar solicitudes aprobadas.']);
            }

            $actor = $request->user()->id;
            $now = now(self::ZONE);
            if ($record->type_code === 'vacation') {
                $this->lockVacationBalance($record->employee_id);
                $charges = DB::table('vacation_ledger as charge')->where('charge.employee_id', $record->employee_id)
                    ->where('charge.request_id', $id)->where('charge.entry_type', 'leave_approved')->where('charge.delta_days', '<', 0)
                    ->whereNotExists(fn (Builder $query) => $query->from('vacation_ledger as reversal')
                        ->whereColumn('reversal.reversed_entry_id', 'charge.id'))
                    ->get(['charge.id', 'charge.delta_days', 'charge.grant_id', 'charge.request_day_id']);
                foreach ($charges as $charge) {
                    DB::table('vacation_ledger')->insert([
                        'employee_id' => $record->employee_id, 'request_id' => $id, 'entry_date' => $now->toDateString(),
                        'recorded_at' => now('UTC'), 'entry_type' => 'leave_cancelled', 'delta_days' => ltrim($charge->delta_days, '-'),
                        'grant_id' => $charge->grant_id, 'request_day_id' => $charge->request_day_id,
                        'reversed_entry_id' => $charge->id, 'source_key' => 'leave-cancellation:'.$charge->id, 'actor_user_id' => $actor,
                    ]);
                }
            }

            DB::table('leave_requests')->where('id', $id)->update([
                'state' => 'cancelled', 'updated_at' => $now->toDateTimeString(),
            ]);
            $this->audit->record($actor, 'leave_request', $id, 'cancelled', ['state' => 'approved'], ['state' => 'cancelled']);
        });

        return to_route('admin.leave.show', $id)->with('success', 'Solicitud cancelada.');
    }

    private function lockVacationBalance(int $employee): void
    {
        abort_unless(DB::table('employees')->where('id', $employee)->lockForUpdate()->first(['id']) !== null, 404);
    }

    private function chargeVacation(int $id, int $employee, string $days, int $actor, DateTimeInterface $now): void
    {
        DB::table('vacation_ledger')->insert([
            'employee_id' => $employee, 'request_id' => $id, 'entry_date' => $now->format('Y-m-d'), 'recorded_at' => now('UTC'),
            'entry_type' => 'leave_approved', 'delta_days' => '-'.$days, 'source_key' => 'leave-approval:'.$id,
            'actor_user_id' => $actor,
        ]);
    }

    private function canDecide(Request $request, object $record): bool
    {
        return $request->user()->id === (int) $record->approver_user_id
            && $request->user()->can('leave.decide')
            && $this->isTalentHuman($request->user()->id);
    }

    private function requests(int $company): Builder
    {
        return DB::table('leave_requests as r')->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->join('leave_request_types as t', 't.id', '=', 'r.request_type_id')->where('e.company_id', $company)
            ->where('t.company_id', $company)->whereNotNull('r.calendar_summary');
    }

    private function isTalentHuman(int $user): bool
    {
        return DB::table('users as u')->join('role_user as ru', 'ru.user_id', '=', 'u.id')
            ->join('roles as role', 'role.id', '=', 'ru.role_id')->where('role.key', AdminAccess::TALENT_HUMAN)
            ->where('u.id', $user)->where('u.active', true)->whereNotNull('u.email_verified_at')->exists();
    }

    private function types(int $company): array
    {
        $types = DB::table('leave_request_types')->where('company_id', $company)->orderBy('id')->get(['id', 'name']);
        $reasons = DB::table('leave_reasons')->whereIn('request_type_id', $types->pluck('id'))->where('active', true)
            ->orderBy('id')->get(['id', 'name', 'request_type_id'])->groupBy('request_type_id');

        return $types->map(fn (object $type) => [...(array) $type, 'reasons' => $reasons->get($type->id, collect())->map(fn (object $reason) => ['id' => $reason->id, 'name' => $reason->name])])->all();
    }

    private function employeeQuery(int $company): Builder
    {
        $today = now(self::ZONE)->toDateString();
        $assignment = DB::table('employee_assignments as a')->whereColumn('a.employee_id', 'e.id')
            ->where('a.valid_from', '<=', $today)->where(fn (Builder $q) => $q->whereNull('a.valid_to')->orWhere('a.valid_to', '>=', $today))
            ->orderByDesc('a.valid_from')->orderByDesc('a.id')->limit(1);

        return DB::table('employees as e')->where('e.company_id', $company)->whereNull('e.archived_at')
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')->leftJoinLateral($assignment, 'assignment')
            ->leftJoin('branches as b', fn ($join) => $join->whereRaw('b.id = coalesce(p.branch_id, assignment.branch_id)')->where('b.company_id', $company))
            ->leftJoin('positions as j', fn ($join) => $join->whereRaw('j.id = coalesce(p.position_id, assignment.position_id)')->where('j.company_id', $company))
            ->leftJoin('areas as area', 'area.id', '=', 'assignment.area_id')
            ->leftJoin('departments as department', fn ($join) => $join->on('department.id', '=', 'area.department_id')->where('department.company_id', $company))
            ->select(['e.id', 'e.employee_code as code', 'b.id as branch_id', 'b.name as branch', 'j.name as position'])
            ->selectRaw("coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name)) as name")
            ->selectRaw('case when department.id is not null then area.name end as area');
    }

    private function employee(int $company, int $employee): object
    {
        $record = $this->employeeQuery($company)->where('e.id', $employee)->first();
        if (! $record || ! $record->branch_id) {
            throw ValidationException::withMessages(['employee_id' => 'Seleccione un empleado de la empresa con sucursal asignada.']);
        }

        return $record;
    }

    private function rangeRules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'min:1'], 'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'half_days' => ['sometimes', 'array', 'max:366'], 'half_days.*' => ['required', 'date_format:Y-m-d', 'distinct'],
        ];
    }

    private function summary(int $company, object $employee, array $input): array
    {
        if (CarbonImmutable::parse($input['start_date'])->diffInDays(CarbonImmutable::parse($input['end_date'])) >= 366) {
            throw ValidationException::withMessages(['end_date' => 'El rango no puede superar 366 días.']);
        }

        return $this->calendar->preview($company, (int) $employee->branch_id, $input['start_date'], $input['end_date'], $input['half_days'] ?? []);
    }

    private function needle(string $value): string
    {
        return '%'.addcslashes($value, '\\%_').'%';
    }
}
