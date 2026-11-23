<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class EmployeeController extends Controller
{
    private const SENSITIVE = ['identity_document', 'identity_complement', 'phone', 'email', 'address', 'reported_salary'];

    private const PROFILE = ['full_name', 'sex', 'branch_id', 'position_id', 'phone', 'email', 'address', 'reported_salary'];

    private const FIELDS = ['employee_code', 'company_id', 'identity_document', 'identity_complement', 'date_of_birth', 'hire_date', 'seniority_date', 'termination_date', 'status', 'archived_at', ...self::PROFILE];

    private const FULL_NAME = "coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name))";

    public function index(Request $request): Response
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(['current', 'archived', 'all', 'ACTIVE', 'INACTIVE'])],
        ]);
        $state = $filter['state'] ?? 'current';
        $query = DB::table('employees as e')->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->leftJoin('branches as b', 'b.id', '=', 'p.branch_id')
            ->leftJoin('positions as j', 'j.id', '=', 'p.position_id');
        if ($state === 'archived') {
            $query->whereNotNull('e.archived_at');
        } elseif ($state !== 'all') {
            $query->whereNull('e.archived_at');
            if ($state !== 'current') {
                $query->where('e.status', $state);
            }
        }
        if (isset($filter['branch'])) {
            $query->where('p.branch_id', $filter['branch']);
        }
        if (isset($filter['q'])) {
            $needle = '%'.addcslashes(mb_strtolower($filter['q']), '\\%_').'%';
            $query->where(fn ($search) => $search->whereRaw('lower(e.employee_code) like ?', [$needle])
                ->orWhereRaw('lower('.self::FULL_NAME.') like ?', [$needle]));
        }
        $employees = $query->orderBy('e.employee_code')->orderBy('e.id')
            ->select(['e.id', 'e.employee_code', 'e.status', 'e.archived_at', 'b.name as branch', 'j.name as position'])
            ->selectRaw(self::FULL_NAME.' as full_name')->paginate(20)->withQueryString();

        return Inertia::render('admin/Employees', [
            'employees' => $employees, 'filters' => [...$filter, 'state' => $state],
            'branches' => DB::table('branches')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(int $employee): Response
    {
        $entry = $this->find($employee);
        $viewSensitive = Gate::allows('employees.sensitive.view');
        $viewVacation = Gate::allows('vacations.view');
        $history = null;
        if (Gate::allows('employees.audit')) {
            $query = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_user_id')
                ->where('a.entity_type', 'employee')->where('a.entity_id', $employee);
            if (! $viewVacation) {
                $query->where('a.action', '!=', 'vacation_adjusted');
            }
            $history = $query->orderByDesc('a.id')->paginate(15, ['a.id', 'a.actor_user_id', 'a.action', 'a.old_values_json', 'a.new_values_json', 'a.created_at', 'u.name as actor'], 'history')
                ->withQueryString()->through(fn ($item) => [
                    'id' => $item->id, 'actor' => $item->actor, 'actor_user_id' => $item->actor_user_id,
                    'action' => $item->action, 'created_at' => $item->created_at,
                    'before' => $this->visible(json_decode($item->old_values_json ?? 'null', true), $viewSensitive),
                    'after' => $this->visible(json_decode($item->new_values_json ?? 'null', true), $viewSensitive),
                ]);
        }
        $vacation = null;
        if ($viewVacation) {
            $ledger = DB::table('vacation_ledger')->where('employee_id', $employee);
            $vacation = [
                'balance' => $this->balance($employee),
                'movements' => $ledger->orderByDesc('id')->paginate(15, ['id', 'entry_date', 'entry_type', 'delta_days', 'note'], 'vacations')->withQueryString(),
            ];
        }

        return Inertia::render('admin/EmployeeDetail', [
            'employee' => [...$this->visible($this->snapshot($entry), $viewSensitive), 'id' => $employee,
                'branch' => DB::table('branches')->where('id', $entry->branch_id)->value('name'),
                'position' => DB::table('positions')->where('id', $entry->position_id)->value('name'),
                'company' => DB::table('companies')->where('id', $entry->company_id)->value('legal_name')],
            'vacation' => $vacation, 'history' => $history,
        ]);
    }

    public function form(?int $employee = null): Response
    {
        $entry = $employee === null ? null : $this->find($employee);
        abort_if($entry?->archived_at !== null, 404);

        return Inertia::render('admin/EmployeeForm', [
            'employee' => $entry === null ? null : [...$this->visible($this->snapshot($entry), Gate::allows('employees.sensitive.view')), 'id' => $employee],
            'companies' => DB::table('companies')->orderBy('legal_name')->get(['id', 'legal_name', 'active']),
            'branches' => DB::table('branches')->orderBy('name')->get(['id', 'name', 'company_id']),
            'positions' => DB::table('positions')->orderBy('name')->get(['id', 'name', 'company_id']),
        ]);
    }

    public function save(Request $request, AdminAudit $audit, ?int $employee = null): RedirectResponse
    {
        $creating = $employee === null;
        $id = DB::transaction(function () use ($request, $audit, $employee, $creating): int {
            $entry = $creating ? null : $this->find($employee, lock: true);
            abort_if($entry?->archived_at !== null, 404);
            $company = $entry?->company_id ?? $request->input('company_id');
            $rules = [
                'employee_code' => $creating ? ['required', 'string', 'max:40', 'regex:/\A[A-Za-z0-9_-]+\z/', Rule::unique('employees')] : ['prohibited'],
                'company_id' => $creating ? ['required', 'integer', Rule::exists('companies', 'id')->where('active', true)] : ['prohibited'],
                'full_name' => ['required', 'string', 'max:200', 'regex:/\S+\s+\S/u'],
                'status' => ['required', Rule::in(['ACTIVE', 'INACTIVE', $entry?->status ?? 'ACTIVE'])],
                'sex' => ['sometimes', 'nullable', 'string', 'max:10'],
                'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $company)],
                'position_id' => ['sometimes', 'nullable', 'integer', Rule::exists('positions', 'id')->where('company_id', $company)],
                'hire_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
                'seniority_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
                'date_of_birth' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
                'termination_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            ];
            $sensitive = [
                'identity_document' => ['nullable', 'string', 'max:60'],
                'identity_complement' => ['nullable', 'string', 'max:12'],
                'phone' => ['nullable', 'string', 'max:80'],
                'email' => ['nullable', 'string', 'max:255'],
                'address' => ['nullable', 'string', 'max:255'],
                'reported_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            ];
            foreach ($sensitive as $field => $fieldRules) {
                if ($request->exists($field)) {
                    Gate::authorize('employees.sensitive.update');
                    $rules[$field] = $fieldRules;
                }
            }

            $data = $request->validate($rules);
            $basic = Arr::except($data, self::PROFILE);
            $parts = preg_split('/\s+/u', $data['full_name']);
            if ($creating || $data['full_name'] !== $entry->full_name) {
                $basic['first_surname'] = array_shift($parts);
                $basic['second_surname'] = count($parts) > 1 ? array_shift($parts) : null;
                $basic['first_name'] = array_shift($parts);
                $basic['middle_name'] = $parts ? implode(' ', $parts) : null;
                validator($basic, [
                    'first_surname' => ['max:100'], 'second_surname' => ['nullable', 'max:100'],
                    'first_name' => ['max:100'], 'middle_name' => ['nullable', 'max:100'],
                ])->validate();
            }
            $basic['updated_at'] = now('UTC');
            if ($creating) {
                $employee = DB::table('employees')->insertGetId([...$basic, 'document_type' => 'CI', 'created_at' => $basic['updated_at']]);
            } else {
                DB::table('employees')->where('id', $employee)->update($basic);
            }
            DB::table('employee_profiles')->updateOrInsert(['employee_id' => $employee], Arr::only($data, self::PROFILE));
            $before = $entry === null ? null : $this->snapshot($entry);
            $after = $this->snapshot($this->find($employee));
            if ($before !== null) {
                $keys = array_filter(array_keys($after), fn ($key) => $before[$key] !== $after[$key]);
                $before = Arr::only($before, $keys);
                $after = Arr::only($after, $keys);
            }
            $audit->record($request->user()->id, 'employee', $employee, $creating ? 'created' : 'updated', $before, $after);

            return $employee;
        });

        return $this->backToEmployee($id, 'Ficha guardada.');
    }

    public function archive(Request $request, int $employee, AdminAudit $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $employee, $audit): void {
            $entry = $this->find($employee, lock: true);
            if ($entry->archived_at === null) {
                $at = now('UTC')->toDateTimeString();
                DB::table('employees')->where('id', $employee)->update(['archived_at' => $at, 'updated_at' => $at]);
                $audit->record($request->user()->id, 'employee', $employee, 'archived', ['archived_at' => null], ['archived_at' => $at]);
            }
        });

        return Gate::allows('employees.view')
            ? to_route('admin.employees.index')->with('success', 'Ficha archivada.')
            : to_route('dashboard')->with('success', 'Ficha archivada.');
    }

    public function adjust(Request $request, int $employee, AdminAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'balance' => ['required', 'numeric', 'decimal:0,2', 'between:-99999999.99,99999999.99'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        DB::transaction(function () use ($request, $employee, $audit, $data): void {
            abort_if($this->find($employee, lock: true)->archived_at !== null, 404);
            $before = $this->balance($employee);
            $after = number_format((float) $data['balance'], 2, '.', '');
            if ($before === $after) {
                return;
            }
            $delta = (int) round((float) $after * 100) - (int) round((float) ($before ?? 0) * 100);
            if (abs($delta) > 9999999999) {
                throw ValidationException::withMessages(['balance' => 'La diferencia excede el límite de un ajuste.']);
            }
            $now = now('UTC');
            DB::table('vacation_ledger')->insert([
                'employee_id' => $employee, 'entry_type' => 'MANUAL_ADJUSTMENT',
                'entry_date' => $now->setTimezone('America/La_Paz')->toDateString(), 'recorded_at' => $now,
                'delta_days' => number_format($delta / 100, 2, '.', ''), 'note' => $data['reason'],
                'actor_user_id' => $request->user()->id, 'source_key' => 'employee-adjustment:'.Str::uuid(),
            ]);
            $audit->record($request->user()->id, 'employee', $employee, 'vacation_adjusted', ['balance' => $before], ['balance' => $after, 'reason' => $data['reason']]);
        });

        return $this->backToEmployee($employee, 'Saldo actualizado.');
    }

    private function find(int $employee, bool $lock = false): object
    {
        if ($lock && ! DB::table('employees')->where('id', $employee)->lockForUpdate()->first(['id'])) {
            abort(404);
        }
        $entry = DB::table('employees as e')->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->where('e.id', $employee)->select('e.*', 'p.branch_id', 'p.position_id', 'p.sex', 'p.phone', 'p.email', 'p.address', 'p.reported_salary')
            ->selectRaw(self::FULL_NAME.' as full_name')->first();
        abort_unless($entry, 404);

        return $entry;
    }

    private function snapshot(object $employee): array
    {
        return Arr::only((array) $employee, self::FIELDS);
    }

    private function visible(?array $values, bool $sensitive): ?array
    {
        return $values === null || $sensitive ? $values : Arr::except($values, self::SENSITIVE);
    }

    private function balance(int $employee): ?string
    {
        return DB::table('vacation_ledger')->where('employee_id', $employee)
            ->selectRaw('sum(delta_days) as balance')->value('balance');
    }

    private function backToEmployee(int $id, string $message): RedirectResponse
    {
        return Gate::allows('employees.view')
            ? to_route('admin.employees.show', $id)->with('success', $message)
            : to_route('dashboard')->with('success', $message);
    }
}
