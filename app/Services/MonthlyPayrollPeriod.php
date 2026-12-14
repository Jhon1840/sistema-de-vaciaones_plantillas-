<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

final class MonthlyPayrollPeriod
{
    public const ZONE = 'America/La_Paz';

    public function __construct(
        private MonthlyPayrollUpload $upload,
        private PayrollCalculation $calculation,
        private PayrollAttendanceCalendar $attendanceCalendar,
        private AdminAudit $audit,
        private CommissionWorkbook $commissionWorkbook,
        private PayrollImportService $imports,
    ) {}

    public function start(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, self::ZONE);
    }

    public function deadline(CarbonImmutable $start): CarbonImmutable
    {
        return $start->addMonth()->addDays(4)->endOfDay();
    }

    /** @return array<string, array{label: string, status: string, current: bool, closed_at: ?string}> */
    public function months(int $companyId): array
    {
        $now = CarbonImmutable::now(self::ZONE);
        $current = $now->startOfMonth();
        $previous = $current->subMonth();
        $hasOpening = $this->upload->openingBatch($companyId) !== null;
        $periods = DB::table('payroll_periods')->where('company_id', $companyId)
            ->where('period_start', '<=', $current->toDateString())
            ->get(['year', 'month', 'status', 'closed_at'])
            ->keyBy(fn (stdClass $period): string => sprintf('%04d-%02d', $period->year, $period->month));
        $keys = [...$periods->keys(), $current->format('Y-m')];
        if ($hasOpening) {
            $keys[] = $previous->format('Y-m');
            if ($periods->isNotEmpty()) {
                for ($month = $this->start((string) $periods->keys()->min()); $month->lessThan($current); $month = $month->addMonth()) {
                    $keys[] = $month->format('Y-m');
                }
            }
        }
        rsort($keys, SORT_STRING);
        $months = [];
        foreach (array_unique($keys) as $key) {
            $start = $this->start($key);
            $period = $periods->get($key);
            $months[$key] = [
                'label' => ucfirst($start->settings(['locale' => 'es'])->isoFormat('MMMM [de] YYYY')),
                'status' => $this->status($start, $now, $period?->status, $hasOpening),
                'current' => $start->equalTo($current),
                'closed_at' => $period?->closed_at === null ? null : CarbonImmutable::parse($period->closed_at, 'UTC')->setTimezone(self::ZONE)->format('d/m/Y H:i'),
            ];
        }

        return $months;
    }

    /** @return array<string, mixed> */
    public function preview(int $companyId, CarbonImmutable $start): array
    {
        $period = $this->period($companyId, $start)->first();
        $now = CarbonImmutable::now(self::ZONE);
        $status = $this->status($start, $now, $period?->status, $this->upload->openingBatch($companyId) !== null);
        $data = $this->emptyCalculation();
        $run = null;
        if (in_array($status, ['open', 'reopened'], true)) {
            $data = $this->calculate($companyId, $start, $period?->id);
        }
        if ($status === 'closed') {
            $run = DB::table('payroll_runs')->where('period_id', $period->id)
                ->where('status', 'CLOSED')->whereNull('source_import_batch_id')
                ->where('calculation_config_json->origin', 'live')->orderByDesc('run_version')->first();
            if ($run !== null) {
                $config = json_decode($run->calculation_config_json, true, flags: JSON_THROW_ON_ERROR);
                $data = $config['attendance'] + $data;
                $data['rows'] = DB::table('payroll_items')->where('run_id', $run->id)->orderBy('id')
                    ->pluck('snapshot_json')->map(fn (string $row): array => json_decode($row, true, flags: JSON_THROW_ON_ERROR))->all();
            }
        }

        return $data + [
            'closed_run_id' => $run?->id,
            'status' => $status,
            'closed_at' => $period?->closed_at,
            'closed_by' => $period?->closed_by_user_id === null ? null : DB::table('users')->where('id', $period->closed_by_user_id)->value('name'),
            'reopening' => $period === null ? null : $this->latestReopening((int) $period->id),
        ];
    }

    private function latestReopening(int $periodId): ?stdClass
    {
        return DB::table('audit_logs as audit')
            ->leftJoin('users as actor', 'actor.id', '=', 'audit.actor_user_id')
            ->where(['audit.entity_type' => 'payroll_period', 'audit.entity_id' => $periodId, 'audit.action' => 'reopen'])
            ->orderByDesc('audit.id')->first(['audit.id', 'audit.created_at', 'actor.name',
                DB::raw("audit.new_values_json->>'reason' as reason")]);
    }

    private function status(CarbonImmutable $start, CarbonImmutable $now, ?string $stored, bool $hasOpening): string
    {
        return match (true) {
            $stored === 'CLOSED' => 'closed',
            $start->greaterThan($now) => 'future',
            $stored === 'REOPENED' => 'reopened',
            $now->greaterThan($this->deadline($start)) => 'expired',
            ! $hasOpening => 'setup',
            default => 'open',
        };
    }

    /** @param array<string, mixed> $data */
    public function fingerprint(array $data): string
    {
        return hash('sha256', json_encode([
            $data['rows'], $data['through'], $data['review'], $data['missing_attendance'], $data['reopening']->id ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $data */
    public function saveInputs(int $companyId, CarbonImmutable $start, int $employeeId, int $actor, array $data): void
    {
        $fields = [...array_keys(PayrollCalculation::MONTHLY_FIELDS), 'notes'];
        $this->writeInputs($companyId, $start, $employeeId, $actor, array_intersect_key($data, array_flip($fields)), $fields);
    }

    public function approvedPrecision(int $companyId, CarbonImmutable $start): bool
    {
        return $start->format('Y-m') >= '2026-12' && DB::table('companies')->where('id', $companyId)->where('code', 'LATCO')->exists();
    }

    public function saveCell(int $companyId, CarbonImmutable $start, int $employeeId, int $actor, string $field, ?string $value): void
    {
        abort_unless(GeneratedPayrollWorkbook::isEditable($field), 404);
        validator(['value' => $value], ['value' => ['nullable', ...GeneratedPayrollWorkbook::cellRules($field, $this->approvedPrecision($companyId, $start))]])->validate();
        $this->writeInputs($companyId, $start, $employeeId, $actor, [$field => $value], [$field]);
    }

    public function manualHistory(int $companyId, CarbonImmutable $start): LengthAwarePaginator
    {
        $periodId = $this->period($companyId, $start)->value('id');
        $labels = [
            ...GeneratedPayrollWorkbook::COLUMNS,
            'seniority_base' => 'Base de antigüedad',
            'afp_percent' => 'Tasa base AFP (%)',
            'afp_tiers' => 'Tramos adicionales AFP',
        ];

        return DB::table('audit_logs as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_user_id')
            ->leftJoin('employees as e', fn (JoinClause $join) => $join
                ->where('e.company_id', $companyId)->whereRaw("e.id::text = a.new_values_json->>'employee_id'"))
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->whereIn('a.entity_type', ['monthly_payroll_input', 'employee_payroll_profile'])
            ->where('a.action', 'update')->where('a.new_values_json->period_id', (string) $periodId)
            ->orderByDesc('a.id')
            ->select(['a.old_values_json', 'a.new_values_json', 'a.created_at', 'actor.name as actor', 'e.employee_code'])
            ->selectRaw("coalesce(p.full_name, nullif(concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name), '')) as employee")
            ->paginate(20)
            ->through(function (stdClass $event) use ($labels): array {
                $before = json_decode($event->old_values_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $after = json_decode($event->new_values_json, true, flags: JSON_THROW_ON_ERROR);
                $changes = [];
                foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
                    $column = $field === 'commission_bonus_override' ? 'other_bonuses' : $field;
                    if (! isset($labels[$column]) || ($before[$field] ?? null) === ($after[$field] ?? null)) {
                        continue;
                    }

                    $old = array_key_exists($column, $before['cell_values'] ?? []) ? $before['cell_values'][$column] : ($before[$field] ?? null);
                    $new = array_key_exists($column, $after['cell_values'] ?? []) ? $after['cell_values'][$column] : ($after[$field] ?? null);
                    $changes[$column] = [
                        'column' => $labels[$column],
                        'before' => $this->historyValue($old, $field),
                        'after' => $this->historyValue($new, $field),
                    ];
                }

                return [
                    'employee' => $event->employee, 'code' => $event->employee_code, 'actor' => $event->actor,
                    'at' => CarbonImmutable::parse($event->created_at, 'UTC')->setTimezone(self::ZONE)->format('d/m/Y H:i:s'),
                    'changes' => $changes,
                ];
            });
    }

    private function historyValue(mixed $value, string $field): string
    {
        if ($field === 'commission_bonus_override' && is_array($value)) {
            $value = $value['amount'];
        }
        if ($field === 'afp_tiers' && is_array($value)) {
            return $value === [] ? 'Sin tramos' : implode(' · ', array_map(
                fn (array $tier): string => 'Sobre Bs '.$tier['threshold'].': '.$tier['percent'].' %',
                $value,
            ));
        }
        if (is_numeric($value) && $field !== 'number'
            && (GeneratedPayrollWorkbook::cellInputType($field) === 'number'
                || in_array($field, ['seniority_base', 'afp_percent', 'commission_bonus_override'], true))) {
            $decimal = BigDecimal::of($value)->strippedOfTrailingZeros();

            return (string) $decimal->toScale(max(2, $decimal->getScale()));
        }

        return $value === null ? 'Automático / sin ajuste' : ((string) $value === '' ? '—' : (string) $value);
    }

    /** Synchronizes changed defaults while the employee save holds the company lock. */
    public function syncEmployeeAdvance(int $companyId, int $employeeId, int $actor, array $before, array $after): void
    {
        $fields = [];
        if ($before['advance_flag'] !== $after['advance_flag']) {
            $fields[] = 'advance_flag';
        }
        if ($before['default_advance'] !== $after['default_advance']) {
            $fields[] = 'advance';
        }
        if ($fields === []) {
            return;
        }

        $now = CarbonImmutable::now(self::ZONE);
        $current = $now->startOfMonth();
        $previous = $current->subMonth();
        $first = $now->greaterThan($this->deadline($previous)) ? $current : $previous;
        $records = DB::table('monthly_payroll_inputs as i')->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('p.company_id', $companyId)->whereIn('p.status', ['OPEN', 'REOPENED'])->where('i.employee_id', $employeeId)
            ->whereBetween('p.period_start', [$first->toDateString(), $current->toDateString()])
            ->get(['i.id', 'i.period_id', 'i.inputs']);
        foreach ($records as $record) {
            $prior = json_decode($record->inputs, true, flags: JSON_THROW_ON_ERROR);
            $inputs = array_diff_key($prior, array_flip($fields));
            if ($inputs === $prior) {
                continue;
            }

            DB::table('monthly_payroll_inputs')->where('id', $record->id)->update(['inputs' => json_encode($inputs, JSON_THROW_ON_ERROR)]);
            $key = ['period_id' => $record->period_id, 'employee_id' => $employeeId];
            $this->audit->record($actor, 'monthly_payroll_input', $record->id, 'sync_employee_advance', $key + $prior, $key + $inputs);
        }
    }

    /** @return array<int, string> */
    public function excludedEmployees(int $companyId, CarbonImmutable $start): array
    {
        $periodId = $this->period($companyId, $start)->value('id');
        if ($periodId === null) {
            return [];
        }

        return $this->employees($companyId, $start)
            ->whereExists($this->employeeExclusions($periodId))
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->select('e.id')
            ->selectRaw("concat(e.employee_code, ' · ', coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name))) as label")
            ->orderBy('label')->pluck('label', 'e.id')->all();
    }

    public function setEmployeeExcluded(int $companyId, CarbonImmutable $start, int $employeeId, int $actor, bool $excluded): void
    {
        DB::transaction(function () use ($companyId, $start, $employeeId, $actor, $excluded): void {
            $period = $this->lockOpenPeriod($companyId, $start);
            if (! $this->employees($companyId, $start)->where('e.id', $employeeId)->exists()) {
                $this->reject('El empleado no corresponde a esta planilla.');
            }

            $key = ['period_id' => $period->id, 'employee_id' => $employeeId];
            $records = DB::table('payroll_employee_exclusions');
            $changed = $excluded ? $records->insertOrIgnore($key) : $records->where($key)->delete();
            if ($changed === 0) {
                $this->reject($excluded ? 'El empleado ya fue quitado de esta planilla.' : 'El empleado no está en la lista de quitados de esta planilla.');
            }

            $this->audit->record($actor, 'payroll_period', $period->id, $excluded ? 'exclude_employee' : 'restore_employee',
                ['employee_id' => $employeeId, 'excluded' => ! $excluded], ['employee_id' => $employeeId, 'excluded' => $excluded]);
        });
    }

    public function importCommissions(UploadedFile $file, int $companyId, CarbonImmutable $start, int $actor): void
    {
        ['sheet' => $sheet, 'rows' => $rows] = $this->commissionWorkbook->read($file->getPathname());
        $sourcePath = null;
        try {
            DB::transaction(function () use ($file, $companyId, $start, $actor, $sheet, $rows, &$sourcePath): void {
                $period = $this->lockOpenPeriod($companyId, $start);
                $employees = $this->employees($companyId, $start)->pluck('e.id', 'e.employee_code');
                foreach ($rows as $row) {
                    if (! $employees->has($row['code'])) {
                        throw ValidationException::withMessages([
                            'file' => "Fila {$row['row_number']}: el empleado {$row['code']} no figura en la planilla de este mes.",
                        ]);
                    }
                }

                $batch = $this->imports->registerSource(
                    $companyId, $actor, $file->getClientOriginalName(), 'xlsx', $file->getContent(), PayrollImportService::COMMISSIONS,
                );
                $sourcePath = DB::table('import_batches')->where('id', $batch)->value('storage_path');
                $now = now('UTC');
                foreach (array_chunk($rows, 250) as $chunk) {
                    DB::table('import_rows')->insert(array_map(fn (array $row): array => [
                        'batch_id' => $batch,
                        'row_number' => $row['row_number'],
                        'external_key' => $row['code'],
                        'employee_id' => $employees->get($row['code']),
                        'row_data_json' => json_encode(['amount' => $row['amount']], JSON_THROW_ON_ERROR),
                        'status' => 'IMPORTED',
                        'processed_at' => $now,
                    ], $chunk));
                }
                DB::table('import_batches')->where('id', $batch)->update([
                    'payroll_period_id' => $period->id,
                    'source_sheet' => $sheet,
                    'status' => 'COMMITTED',
                    'committed_at' => $now,
                    'total_rows' => count($rows),
                    'accepted_rows' => count($rows),
                    'valid_rows' => count($rows),
                    'imported_rows' => count($rows),
                ]);
            });
        } catch (Throwable $exception) {
            if (is_string($sourcePath)) {
                Storage::disk('local')->delete($sourcePath);
            }

            throw $exception;
        }
    }

    /** @return list<stdClass> */
    public function commissionHistory(int $companyId, CarbonImmutable $start): array
    {
        return array_values($this->commissionBatches($companyId)
            ->where('b.payroll_period_id', $this->period($companyId, $start)->select('id'))
            ->join('users as uploader', 'uploader.id', '=', 'b.actor_user_id')
            ->orderByDesc('b.id')->get(['b.original_filename', 'b.source_uploaded_at', 'uploader.name as uploaded_by'])->all());
    }

    private function commissionBatches(int $companyId): Builder
    {
        return DB::table('import_batches as b')->where([
            'b.company_id' => $companyId, 'b.import_type' => PayrollImportService::COMMISSIONS, 'b.status' => 'COMMITTED',
        ]);
    }

    private function currentCommissionRows(int $companyId, ?int $periodId): Builder
    {
        return DB::table('import_rows')->where('batch_id', $this->commissionBatches($companyId)
            ->where('b.payroll_period_id', $periodId)->latest('b.id')->limit(1)->select('b.id'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     */
    private function writeInputs(int $companyId, CarbonImmutable $start, int $employeeId, int $actor, array $data, array $fields): void
    {
        DB::transaction(function () use ($companyId, $start, $employeeId, $actor, $data, $fields): void {
            $period = $this->lockOpenPeriod($companyId, $start);
            abort_unless($this->employees($companyId, $start)->whereNotExists($this->employeeExclusions($period->id))
                ->where('e.id', $employeeId)->exists(), 404);
            $records = DB::table('monthly_payroll_inputs');
            $key = ['period_id' => $period->id, 'employee_id' => $employeeId];
            $before = (clone $records)->where($key)->first();
            $prior = $before === null ? [] : json_decode($before->inputs, true, flags: JSON_THROW_ON_ERROR);
            $commissionOverride = null;
            if (in_array('other_bonuses', $fields, true)) {
                $commission = $this->currentCommissionRows($companyId, $period->id)->where('employee_id', $employeeId)
                    ->selectRaw("batch_id, row_data_json->>'amount' as amount")->first();
                if ($commission !== null) {
                    $amount = trim((string) ($data['other_bonuses'] ?? ''));
                    if ($amount !== '') {
                        if (BigDecimal::of($amount)->isLessThan($commission->amount)) {
                            throw ValidationException::withMessages([
                                'other_bonuses' => 'El total de Otros bonos debe ser igual o mayor que la comisión del Excel (Bs '.$commission->amount.').',
                            ]);
                        }
                        $commissionOverride = ['batch_id' => (int) $commission->batch_id, 'amount' => $amount];
                    }
                    unset($data['other_bonuses']);
                    $fields = array_diff($fields, ['other_bonuses']);
                }
                $fields[] = 'commission_bonus_override';
            }
            $inputs = array_diff_key($prior, array_flip($fields));
            if ($commissionOverride !== null) {
                $inputs['commission_bonus_override'] = $commissionOverride;
            }
            foreach ($data as $field => $value) {
                if ($value !== null && trim((string) $value) !== '') {
                    $inputs[$field] = trim((string) $value);
                }
            }
            $modified = array_filter(array_unique([...array_keys($prior), ...array_keys($inputs)]),
                fn (string $field): bool => ($prior[$field] ?? null) !== ($inputs[$field] ?? null));
            $columns = array_flip(array_map(fn (string $field): string => $field === 'commission_bonus_override' ? 'other_bonuses' : $field, $modified));
            $beforeCells = $modified === [] ? [] : ($this->calculate($companyId, $start, $period->id, $employeeId)['rows'][0]['cells'] ?? []);
            if (array_key_exists('advance', $data) && isset($inputs['advance'])) {
                $this->saveEmployeeAdvance($employeeId, $actor, $inputs['advance']);
            }
            if ($modified === []) {
                return;
            }
            $values = ['inputs' => json_encode($inputs, JSON_THROW_ON_ERROR)];
            if ($before === null) {
                $id = $records->insertGetId($key + $values);
            } else {
                $id = $before->id;
                $records->where('id', $id)->update($values);
            }
            $afterCells = $this->calculate($companyId, $start, $period->id, $employeeId)['rows'][0]['cells'] ?? [];
            $this->audit->record($actor, 'monthly_payroll_input', $id, 'update',
                $key + $prior + ['cell_values' => array_intersect_key($beforeCells, $columns)],
                $key + $inputs + ['cell_values' => array_intersect_key($afterCells, $columns)]);
        });
    }

    private function saveEmployeeAdvance(int $employeeId, int $actor, string $amount): void
    {
        $key = ['employee_id' => $employeeId];
        $profiles = DB::table('employee_profiles');
        $old = (clone $profiles)->where($key)->value('default_advance');
        $new = (string) BigDecimal::of($amount)->toScale(2);
        if ($old === $new) {
            return;
        }

        $profiles->updateOrInsert($key, ['default_advance' => $new]);
        $this->audit->record($actor, 'employee', $employeeId, 'updated', ['default_advance' => $old], ['default_advance' => $new]);
    }

    public function close(int $companyId, CarbonImmutable $start, int $actor, string $fingerprint): void
    {
        DB::transaction(function () use ($companyId, $start, $actor, $fingerprint): void {
            $period = $this->lockOpenPeriod($companyId, $start);
            $data = $this->calculate($companyId, $start, $period->id);
            if ($period->status === 'REOPENED') {
                $data['reopening'] = $this->latestReopening((int) $period->id);
            }
            if (! hash_equals($this->fingerprint($data), $fingerprint)) {
                $this->reject('La planilla cambió. Revise los importes actualizados y vuelva a confirmar el cierre.');
            }
            if ($data['rows'] === [] || $data['pending'] > 0) {
                $this->reject('Complete los datos pendientes de los empleados antes de cerrar la planilla.');
            }
            $closedAt = now('UTC');
            if ($period->status !== 'REOPENED' && $closedAt->greaterThan($this->deadline($start))) {
                $this->reject('El período está fuera del plazo de edición y cierre.');
            }
            $version = (int) DB::table('payroll_runs')->where('period_id', $period->id)->max('run_version') + 1;
            $run = DB::table('payroll_runs')->insertGetId([
                'period_id' => $period->id, 'run_version' => $version, 'status' => 'CLOSED',
                'calculation_config_json' => json_encode([
                    'origin' => 'live', 'formula_version' => 6, 'base_days' => PayrollCalculation::BASE_DAYS,
                    'opening_batch_id' => $this->upload->openingBatch($companyId),
                    'attendance' => array_intersect_key($data, array_flip(['through', 'review', 'missing_attendance'])),
                ], JSON_THROW_ON_ERROR),
                'generated_by_user_id' => $actor, 'generated_at' => $closedAt, 'closed_at' => $closedAt,
            ]);
            $items = array_map(fn (array $row): array => [
                'run_id' => $run, 'employee_id' => $row['employee_id'], 'salary_snapshot' => $row['cells']['salary'],
                'worked_days' => $row['cells']['worked_days'], 'contributed_days' => $row['cells']['paid_days'],
                'unjustified_absence_days' => $row['absence_days'], 'late_distinct_days' => $row['late_days'],
                'late_discount_equivalent_days' => $row['late_discount_days'], 'total_earnings' => $row['cells']['gross'],
                'total_deductions' => $row['cells']['deductions'], 'net_pay' => $row['cells']['net'],
                'snapshot_json' => json_encode($row, JSON_THROW_ON_ERROR),
            ], $data['rows']);
            foreach (array_chunk($items, 250) as $chunk) {
                DB::table('payroll_items')->insert($chunk);
            }
            DB::table('payroll_periods')->where('id', $period->id)->update([
                'status' => 'CLOSED', 'closed_at' => $closedAt, 'closed_by_user_id' => $actor,
            ]);
            $this->audit->record($actor, 'payroll_period', $period->id, 'close',
                ['status' => $period->status], ['status' => 'CLOSED', 'run_id' => $run]);
        });
    }

    public function reopen(int $companyId, CarbonImmutable $start, int $actor, string $reason): void
    {
        $reason = trim($reason);
        validator(['reason' => $reason], ['reason' => ['required', 'string', 'max:2000']])->validate();

        DB::transaction(function () use ($companyId, $start, $actor, $reason): void {
            $period = $this->lockPeriod($companyId, $start);
            $status = $this->status($start, CarbonImmutable::now(self::ZONE), $period?->status, true);
            if (! in_array($status, ['closed', 'expired'], true)) {
                $this->reject('Solo se pueden reabrir planillas cerradas o vencidas.');
            }

            $id = $period->id ?? $this->createPeriod($companyId, $start, 'REOPENED');
            if ($period !== null) {
                DB::table('payroll_periods')->where('id', $id)->update([
                    'status' => 'REOPENED', 'closed_at' => null, 'closed_by_user_id' => null,
                ]);
            }
            $this->audit->record($actor, 'payroll_period', $id, 'reopen', [
                'status' => strtoupper($status), 'closed_at' => $period?->closed_at, 'closed_by_user_id' => $period?->closed_by_user_id,
            ], ['status' => 'REOPENED', 'reason' => $reason]);
        });
    }

    private function lockPeriod(int $companyId, CarbonImmutable $start): ?stdClass
    {
        abort_unless(DB::table('companies')->where('active', true)->where('id', $companyId)->lockForUpdate()->first() !== null, 404);
        if ($this->upload->openingBatch($companyId) === null) {
            $this->reject('Complete la carga inicial de planillas.');
        }

        return $this->period($companyId, $start)->lockForUpdate()->first();
    }

    private function lockOpenPeriod(int $companyId, CarbonImmutable $start): stdClass
    {
        $period = $this->lockPeriod($companyId, $start);
        $now = CarbonImmutable::now(self::ZONE);
        if ($start->greaterThan($now) || ($period?->status !== 'REOPENED' && $now->greaterThan($this->deadline($start)))) {
            $this->reject('El período está fuera del plazo de edición y cierre.');
        }
        if ($period !== null && ! in_array($period->status, ['OPEN', 'REOPENED'], true)) {
            $this->reject('El período ya se cerró.');
        }

        return $period ?? (object) ['id' => $this->createPeriod($companyId, $start, 'OPEN'), 'status' => 'OPEN'];
    }

    private function createPeriod(int $companyId, CarbonImmutable $start, string $status): int
    {
        return (int) DB::table('payroll_periods')->insertGetId([
            'company_id' => $companyId, 'year' => $start->year, 'month' => $start->month,
            'period_start' => $start->toDateString(), 'period_end' => $start->endOfMonth()->toDateString(), 'status' => $status,
        ]);
    }

    private function period(int $companyId, CarbonImmutable $start): Builder
    {
        return DB::table('payroll_periods')->where([
            'company_id' => $companyId, 'year' => $start->year, 'month' => $start->month,
        ]);
    }

    private function employees(int $companyId, CarbonImmutable $start): Builder
    {
        return DB::table('employees as e')->where('e.company_id', $companyId)
            ->where('e.status', 'ACTIVE')
            ->where(fn (Builder $query) => $query
                ->whereDate('e.hire_date', '<=', $start->endOfMonth()->toDateString())
                ->orWhereNull('e.hire_date'))
            ->where(fn (Builder $query) => $query->whereNull('e.termination_date')->orWhereDate('e.termination_date', '>=', $start->toDateString()))
            ->where(fn (Builder $query) => $query->whereNotNull('e.termination_date')->orWhereNull('e.archived_at')->orWhereDate('e.archived_at', '>=', $start->toDateString()));
    }

    private function employeeExclusions(?int $periodId): Builder
    {
        return DB::table('payroll_employee_exclusions as excluded')
            ->where('excluded.period_id', $periodId)->whereColumn('excluded.employee_id', 'e.id');
    }

    /** @return array<string, mixed> */
    private function calculate(int $companyId, CarbonImmutable $start, ?int $periodId, ?int $employeeId = null): array
    {
        $baseline = $this->upload->openingBatch($companyId);
        $opening = DB::table('payroll_items as item')->join('payroll_runs as run', 'run.id', '=', 'item.run_id')
            ->leftJoin('import_rows as source', fn (JoinClause $join) => $join->on('source.id', '=', 'item.source_import_row_id')
                ->on('source.batch_id', '=', 'run.source_import_batch_id'))
            ->where('run.source_import_batch_id', $baseline)
            ->selectRaw("distinct on (item.employee_id) item.employee_id, item.historical_haber_basico, item.snapshot_json,
                source.row_number, source.row_data_json->>'advance_flag' as advance_flag")
            ->orderBy('item.employee_id')->orderByDesc('item.id');
        $attendance = DB::table('attendance_days as d')->join('attendance_months as m', 'm.id', '=', 'd.attendance_month_id')
            ->where(['m.company_id' => $companyId, 'm.month_start' => $start->toDateString()])
            ->whereColumn('d.work_date', '<=', 'm.through_date')->groupBy('d.employee_id')
            ->selectRaw("d.employee_id, min(m.through_date) as through_date, count(*) filter (where d.status = 'absent') as absences,
                case when count(distinct coalesce(d.branch_id, m.branch_id)) = 1
                    then min(coalesce(d.branch_id, m.branch_id)) end as attendance_branch_id,
                count(*) filter (where d.late_minutes > 0) as late,
                count(*) filter (where d.status = 'review' or d.incomplete_punches) as review");
        $commissions = $this->currentCommissionRows($companyId, $periodId)
            ->selectRaw("employee_id, batch_id, row_data_json->>'amount' as amount");

        $employees = $this->employees($companyId, $start)
            ->when($employeeId !== null, fn (Builder $query) => $query->where('e.id', $employeeId))
            ->whereNotExists($this->employeeExclusions($periodId))
            ->join('companies as company', 'company.id', '=', 'e.company_id')
            ->leftJoin('employee_profiles as p', 'p.employee_id', '=', 'e.id')
            ->leftJoin('branches as b', 'b.id', '=', 'p.branch_id')
            ->leftJoin('positions as j', 'j.id', '=', 'p.position_id')
            ->leftJoinSub($opening, 'opening', 'opening.employee_id', '=', 'e.id')
            ->leftJoinSub($attendance, 'att', 'att.employee_id', '=', 'e.id')
            ->leftJoinSub($commissions, 'commission', 'commission.employee_id', '=', 'e.id')
            ->leftJoin('monthly_payroll_inputs as changes', fn (JoinClause $join) => $join->on('changes.employee_id', '=', 'e.id')
                ->where('changes.period_id', $periodId))
            ->select([
                'e.id', 'e.employee_code', 'e.hire_date', 'e.termination_date', 'e.archived_at', 'e.nationality', 'e.date_of_birth',
                'p.sex', 'p.advance_flag as employee_advance_flag', 'p.default_advance', 'b.id as branch_id', 'b.name as branch', 'j.name as position',
                'company.code as company_code',
                'opening.snapshot_json as opening_snapshot', 'changes.inputs', 'att.absences', 'att.late', 'att.review', 'att.through_date', 'att.attendance_branch_id',
                'opening.row_number as opening_row_number', 'opening.advance_flag', 'commission.amount as commission_amount',
                'commission.batch_id as commission_batch_id',
            ])
            ->selectRaw("coalesce(p.reported_salary, opening.historical_haber_basico) as salary,
                nullif(concat_ws('-', nullif(e.identity_document, ''), nullif(e.identity_complement, '')), '') as document,
                coalesce(p.full_name, concat_ws(' ', e.first_surname, e.second_surname, e.first_name, e.middle_name)) as full_name")
            ->orderBy('b.name')->orderBy('full_name')->orderBy('e.id')->get();
        $flags = $baseline !== null && $employees->contains(fn (stdClass $employee): bool => $employee->opening_row_number !== null && $employee->advance_flag === null)
            ? $this->upload->archivedAdvanceFlags($companyId, $baseline)
            : [];
        $data = $this->emptyCalculation();
        $workdays = $this->attendanceCalendar->workdays($companyId, $start, $employees);
        $pensions = app(PensionRegime::class);
        $regimes = $pensions->forMonth($employees->pluck('id')->all(), $start);
        foreach ($employees as $employee) {
            if ($employee->through_date !== null) {
                $data['through'] = min($data['through'] ?? $employee->through_date, $employee->through_date);
            }
            $data['review'] += (int) $employee->review;
            $data['missing_attendance'] += (int) ($employee->absences === null);
            $advanceFlag = $employee->employee_advance_flag ?? $employee->advance_flag ?? $flags[$employee->opening_row_number] ?? null;
            $pension = $pensions->resolve($regimes->get($employee->id), $employee->date_of_birth, $start);
            $row = $this->row($employee, $start, count($data['rows']) + 1, $advanceFlag, $workdays[$employee->id], $pension);
            $data['pending'] += (int) ($row['issues'] !== []);
            $data['rows'][] = $row;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function row(stdClass $employee, CarbonImmutable $start, int $number, ?string $advanceFlag, int $monthWorkdays, array $pension): array
    {
        $opening = json_decode($employee->opening_snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $storedInputs = json_decode($employee->inputs ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $inputs = array_diff_key($storedInputs, array_flip(PayrollCalculation::CALCULATED_TOTALS));
        $commissionOverride = $inputs['commission_bonus_override'] ?? null;
        unset($inputs['commission_bonus_override']);
        $effectiveInputs = $inputs;
        if ($employee->commission_batch_id !== null) {
            unset($inputs['other_bonuses']);
            if (($commissionOverride['batch_id'] ?? null) === (int) $employee->commission_batch_id) {
                $inputs['other_bonuses'] = $commissionOverride['amount'];
            }
            $effectiveInputs['other_bonuses'] = $inputs['other_bonuses'] ?? $employee->commission_amount;
        }
        $approvedPrecision = $employee->company_code === 'LATCO' && $start->format('Y-m') >= '2026-12';
        $salary = $inputs['salary'] ?? $employee->salary;
        if ($employee->company_code === 'LATCO' && ! $approvedPrecision && $salary !== null && BigDecimal::of($salary)->getScale() > 2) {
            $salary = (string) BigDecimal::of($salary)->toScale(2, \Brick\Math\RoundingMode::HalfUp);
        }
        $hireDate = $inputs['hire_date'] ?? $employee->hire_date;
        $advance = $inputs['advance'] ?? $employee->default_advance ?? '0';
        $end = $start->endOfMonth();
        $seniorityPercent = $hireDate === null ? null : $this->calculation->seniorityPercent($hireDate, $end);
        $departure = $employee->termination_date ?? ($employee->archived_at === null ? null : substr($employee->archived_at, 0, 10));
        $joined = $hireDate !== null && $hireDate >= $start->toDateString() && $hireDate <= $end->toDateString();
        $left = $departure !== null && $departure <= $end->toDateString();
        $defaultDays = $hireDate !== null && $hireDate > $end->toDateString() ? 0 : PayrollCalculation::BASE_DAYS;
        if ($joined || $left) {
            $firstDay = $joined ? (int) substr($hireDate, -2) : 1;
            $lastDay = $left ? (int) substr($departure, -2) : $end->day;
            $defaultDays = min(PayrollCalculation::BASE_DAYS, max(0, $lastDay - $firstDay + 1));
        }
        $days = $inputs['paid_days'] ?? (string) $defaultDays;
        $issues = [];
        if ($salary === null) {
            $issues[] = 'Falta el haber básico';
        }
        if ($hireDate === null) {
            $issues[] = 'Falta la fecha de ingreso';
        }
        $amounts = $this->calculation->calculate($salary, $days, $effectiveInputs + ['advance' => $advance],
            $seniorityPercent ?? '0', $pension['rate'],
            (int) $employee->absences, (int) $employee->late, $monthWorkdays, $approvedPrecision);

        return [
            'employee_id' => (int) $employee->id, 'inputs' => $inputs,
            'pension' => $pension + ['ordinary' => $amounts['pension_ordinary'], 'ans' => $amounts['pension_ans']],
            'commission_amount' => $employee->commission_amount,
            'issues' => $issues, 'default_days' => $defaultDays, 'absence_days' => (int) $employee->absences,
            'late_days' => (int) $employee->late, 'late_discount_days' => $amounts['late_discount_days'],
            'attendance_discount' => $amounts['attendance_discount'], 'attendance_review' => (int) $employee->review,
            'attendance_workdays' => $monthWorkdays,
            'cells' => array_replace([
                'number' => $number, 'code' => $employee->employee_code, 'branch' => $employee->branch ?? ($opening['branch'] ?? null),
                'advance_flag' => $advanceFlag,
                'document' => $employee->document ?? ($opening['identity_document'] ?? null), 'name' => $employee->full_name,
                'nationality' => $employee->nationality, 'birth_date' => $employee->date_of_birth, 'sex' => $employee->sex, 'position' => $employee->position,
                'worked_days' => PayrollCalculation::BASE_DAYS, 'hire_date' => $hireDate,
                'change' => implode('/', array_filter([$left ? 'R' : '', $joined ? 'I' : ''])),
                'change_date' => $left ? $departure : ($joined ? $hireDate : null),
                'salary' => $salary, 'paid_days' => $days, 'seniority_percent' => $seniorityPercent,
                'tax_credit' => $inputs['tax_credit'] ?? '0', 'extra_hours' => $inputs['extra_hours'] ?? '0',
                'production_bonus' => $inputs['production_bonus'] ?? '0', 'other_bonuses' => $inputs['other_bonuses'] ?? '0',
                'sunday_days' => $inputs['sunday_days'] ?? '0', 'sunday_pay' => $inputs['sunday_pay'] ?? '0',
                'rc_iva' => $inputs['rc_iva'] ?? '0', 'advance' => $advance, 'notes' => $inputs['notes'] ?? '',
            ], array_intersect_key($effectiveInputs, GeneratedPayrollWorkbook::COLUMNS), $amounts),
        ];
    }

    /** @return array<string, mixed> */
    private function emptyCalculation(): array
    {
        return ['rows' => [], 'through' => null, 'review' => 0, 'missing_attendance' => 0, 'pending' => 0];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payroll' => $message]);
    }
}
