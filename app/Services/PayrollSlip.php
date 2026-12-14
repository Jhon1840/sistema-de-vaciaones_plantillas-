<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use stdClass;

final class PayrollSlip
{
    public function closedRun(int $company, int $run): ?stdClass
    {
        return DB::table('payroll_runs as runs')
            ->join('payroll_periods as periods', 'periods.id', '=', 'runs.period_id')
            ->where('runs.id', $run)->where('periods.company_id', $company)
            ->where('runs.status', 'CLOSED')->where('periods.status', 'CLOSED')
            ->first(['runs.id', 'periods.year', 'periods.month']);
    }

    /** @return list<array{employee_id: int, cells: array<string, mixed>}> */
    public function rows(int $run, bool $originalPrecision = false): array
    {
        return DB::table('payroll_items as items')
            ->leftJoin('import_rows as source', 'source.id', '=', 'items.source_import_row_id')
            ->where('items.run_id', $run)->orderBy('items.id')
            ->get(['items.employee_id', 'items.snapshot_json', 'items.historical_snapshot_json', 'source.row_data_json'])
            ->map(function (stdClass $item) use ($originalPrecision): array {
                $snapshot = json_decode($item->snapshot_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $source = json_decode($item->row_data_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $historical = json_decode($item->historical_snapshot_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                if ($originalPrecision) {
                    $historical = array_replace($historical, $source['original_amounts'] ?? []);
                }
                $cells = $snapshot['cells'] ?? array_replace([
                    'number' => $source['row_number'] ?? null,
                    'code' => $source['employee_code'] ?? null,
                    'name' => $snapshot['full_name'] ?? null,
                    'document' => $snapshot['identity_document'] ?? null,
                    'hire_date' => $snapshot['hire_date'] ?? null,
                    'branch' => $snapshot['branch'] ?? $source['branch'] ?? null,
                    'advance_flag' => $source['advance_flag'] ?? null,
                ], $source['cells'] ?? []);

                foreach ([
                    'tax_credit' => 'saldo_credito_fiscal', 'salary' => 'haber_basico',
                    'basic' => 'sueldo_basico', 'seniority' => 'bono_antiguedad', 'extra_pay' => 'importe_horas_extras',
                    'production_bonus' => 'bono_produccion', 'other_bonuses' => 'otros_bonos', 'sunday_pay' => 'importe_dominicales',
                    'gross' => 'total_ganado', 'afp' => 'descuento_afp', 'rc_iva' => 'descuento_rc_iva',
                    'other' => 'otros_descuentos', 'advance' => 'anticipo_sueldo', 'deductions' => 'total_descuentos', 'net' => 'liquido_pagable',
                ] as $field => $historicalField) {
                    if (isset($historical[$historicalField])) {
                        $cells[$field] = $historical[$historicalField];
                    }
                }

                if (is_numeric($snapshot['commission_amount'] ?? null) && is_numeric($cells['other_bonuses'] ?? null)) {
                    $total = BigDecimal::of($cells['other_bonuses']);
                    // Older closures could record a manual total below the imported amount.
                    $commission = BigDecimal::min($total, $snapshot['commission_amount']);
                    $cells['commissions'] = (string) $commission;
                    $cells['other_bonuses'] = (string) $total->minus($commission);
                }

                return ['employee_id' => (int) $item->employee_id, 'cells' => $cells];
            })->all();
    }

    /** @param list<int> $employees */
    public function render(stdClass $run, bool $all, array $employees, PayrollRowFilter $filter): string
    {
        $rows = collect($this->rows((int) $run->id))->filter(fn (array $row): bool => $filter->matches($row['cells']));
        $selected = $all ? $rows : $rows->whereInStrict('employee_id', $employees);
        if ($selected->isEmpty() || (! $all && $selected->count() !== count($employees))) {
            throw ValidationException::withMessages(['employees' => 'Selecciona empleados de esta planilla que coincidan con los filtros.'])->errorBag('payroll_slips');
        }

        $incomplete = $selected->filter(fn (array $row): bool => blank($row['cells']['name'] ?? null)
            || ! is_numeric($row['cells']['gross'] ?? null)
            || ! is_numeric($row['cells']['deductions'] ?? null)
            || ! is_numeric($row['cells']['net'] ?? null));
        if ($incomplete->isNotEmpty()) {
            $names = $incomplete->map(fn (array $row): string => $row['cells']['name'] ?? ('Empleado '.$row['employee_id']));
            throw ValidationException::withMessages(['employees' => 'Faltan datos del cierre para emitir las boletas de: '.$names->implode(', ').'.'])->errorBag('payroll_slips');
        }

        $pdf = new Dompdf;
        // Media carta vertical, expresada en puntos (5.5 × 8.5 pulgadas).
        $pdf->setPaper([0, 0, 396, 612]);
        $pdf->loadHtml(view('admin.payroll-slip', [
            'rows' => $selected->pluck('cells'),
            'period' => CarbonImmutable::create($run->year, $run->month, 1)->locale('es')->isoFormat('MMMM-YYYY'),
            'logo' => base64_encode(File::get(public_path('brand/latco-print.jpg'))),
        ])->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }
}
