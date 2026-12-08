<?php

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Ordered columns of the reference extracted from both November workbooks.
    private const FIELDS = ['salary', 'basic', 'gross', 'afp', 'absence_discount', 'deductions', 'net',
        'other', 'rc_iva', 'advance', 'seniority', 'extra_pay', 'production_bonus', 'other_bonuses', 'sunday_pay'];

    public function up(): void
    {
        DB::transaction(function (): void {
            // Keep the existing decimal scale on historical profile values.
            if (DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')
                ->where('table_name', 'employee_profiles')->where('column_name', 'reported_salary')
                ->whereNotNull('numeric_scale')->exists()) {
                DB::statement('ALTER TABLE employee_profiles ALTER COLUMN reported_salary TYPE numeric,
                    ADD CONSTRAINT reported_salary_precision CHECK (abs(reported_salary) < 10000000000000000 AND reported_salary = round(reported_salary, 4))');
            }

            $company = DB::table('companies')->where('code', 'LATCO')->value('id');
            $period = DB::table('payroll_periods')->where(['company_id' => $company, 'year' => 2026, 'month' => 11])->lockForUpdate()->first();
            if ($period === null) {
                return;
            }
            $run = DB::table('payroll_runs')->where('period_id', $period->id)->where('status', 'CLOSED')
                ->whereNull('source_import_batch_id')->where('calculation_config_json->origin', 'live')
                ->orderByDesc('run_version')->lockForUpdate()->first();
            if ($period->status === 'OPEN' && $run === null) {
                // A fresh installation has an opening import but no November close to reconcile.
                return;
            }
            if ($period->status !== 'CLOSED' || $run === null) {
                throw new RuntimeException('Se esperaba el cierre vigente de LATCO de noviembre de 2026.');
            }

            $reference = json_decode(file_get_contents(database_path('data/latco-2026-11.json')), true, flags: JSON_THROW_ON_ERROR);
            $items = DB::table('payroll_items')->where('run_id', $run->id)->lockForUpdate()->get();
            if ($items->count() !== 66 || count($reference) !== 66) {
                throw new RuntimeException('El cierre de noviembre debe contener 66 empleados.');
            }
            foreach ($items as $item) {
                $row = json_decode($item->snapshot_json, true, flags: JSON_THROW_ON_ERROR);
                $cells = &$row['cells'];
                $key = hash('sha256', trim((string) $cells['document']));
                $record = $reference[$key] ?? throw new RuntimeException("Identidad inesperada en el item {$item->id}.");
                unset($reference[$key]);
                $before = array_combine(self::FIELDS, $record['before']);
                $approved = array_combine(self::FIELDS, array_replace($record['before'], $record['approved']));
                $changed = false;
                foreach ($approved as $field => $target) {
                    $value = BigDecimal::of($cells[$field] ?? throw new RuntimeException("Falta {$field} en el item {$item->id}."));
                    if ($value->isEqualTo($target)) {
                        continue;
                    }
                    if (! $value->isEqualTo($before[$field])) {
                        throw new RuntimeException("Importe inesperado en el item {$item->id}, campo {$field}.");
                    }
                    if ($field === 'absence_discount') {
                        // The snapshot also carries the combined attendance deduction.
                        $delta = BigDecimal::of($target)->minus($value);
                        if (isset($row['attendance_discount'])) {
                            $row['attendance_discount'] = (string) BigDecimal::of($row['attendance_discount'])->plus($delta);
                        }
                        if (isset($cells['attendance_discount'])) {
                            $cells['attendance_discount'] = (string) BigDecimal::of($cells['attendance_discount'])->plus($delta);
                        }
                    }
                    $cells[$field] = $target;
                    $changed = true;
                }
                $updates = $changed ? ['snapshot_json' => json_encode($row, JSON_THROW_ON_ERROR)] : [];
                foreach (['total_earnings' => 'gross', 'total_deductions' => 'deductions', 'net_pay' => 'net'] as $column => $field) {
                    $target = BigDecimal::of($approved[$field])->toScale(2, RoundingMode::HalfUp);
                    $stored = BigDecimal::of($item->$column);
                    if (! $stored->isEqualTo($target)) {
                        if (! $stored->isEqualTo($before[$field])) {
                            throw new RuntimeException("Importe inesperado en el item {$item->id}, columna {$column}.");
                        }
                        $updates[$column] = (string) $target;
                    }
                }
                if ($updates !== []) {
                    DB::table('payroll_items')->where('id', $item->id)->update($updates);
                }
                if ($changed && ! BigDecimal::of($before['salary'])->isEqualTo($approved['salary'])) {
                    $superseded = DB::table('audit_logs')->where('entity_type', 'employee')->where('entity_id', $item->employee_id)
                        ->where('created_at', '>=', $run->closed_at)->whereRaw("jsonb_exists(new_values_json::jsonb, 'reported_salary')")->exists();
                    if (! $superseded) {
                        $profile = DB::table('employee_profiles')->where('employee_id', $item->employee_id)->lockForUpdate()->first();
                        $current = $profile?->reported_salary;
                        if ($current === null) {
                            $openingBatch = json_decode($run->calculation_config_json, true, flags: JSON_THROW_ON_ERROR)['opening_batch_id'] ?? null;
                            $current = $openingBatch === null ? null : DB::table('payroll_items as i')
                                ->join('payroll_runs as r', 'r.id', '=', 'i.run_id')
                                ->where('r.source_import_batch_id', $openingBatch)->where('i.employee_id', $item->employee_id)
                                ->orderByDesc('i.id')->value('i.historical_haber_basico');
                        }
                        if ($current !== null && BigDecimal::of($current)->isEqualTo($before['salary'])) {
                            DB::table('employee_profiles')->updateOrInsert(['employee_id' => $item->employee_id], ['reported_salary' => $approved['salary']]);
                        }
                    }
                }
                unset($cells);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión de un cierre aprobado requiere restaurar su respaldo.');
    }
};
