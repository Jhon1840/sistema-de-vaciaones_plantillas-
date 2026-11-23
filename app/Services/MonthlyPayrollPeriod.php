<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MonthlyPayrollPeriod
{
    public function close(int $periodId, int $runId, int $actorId): void
    {
        DB::transaction(function () use ($periodId, $runId, $actorId): void {
            $period = DB::table('payroll_periods')->lockForUpdate()->find($periodId);
            abort_unless($period, 404);
            $run = DB::table('payroll_runs')->where('period_id', $periodId)
                ->orderByDesc('run_version')->lockForUpdate()->first();
            if ($run && (int) $run->id !== $runId) {
                throw ValidationException::withMessages(['run_id' => 'La versión de la planilla cambió. Actualice la página antes de cerrar.']);
            }
            if ($period->status !== 'OPEN' || ! $run || $run->status !== 'DRAFT'
                || ! DB::table('payroll_items')->where('run_id', $run->id)->exists()) {
                throw ValidationException::withMessages([
                    'run_id' => 'Solo se puede cerrar un período abierto con una planilla disponible.',
                ]);
            }

            DB::table('payroll_runs')->where('id', $run->id)->update(['status' => 'CLOSED']);
            DB::table('payroll_periods')->where('id', $periodId)->update([
                'status' => 'CLOSED', 'closed_at' => now('UTC'), 'closed_by_user_id' => $actorId,
            ]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $actorId, 'entity_type' => 'payroll_period', 'entity_id' => $periodId,
                'action' => 'close', 'old_values_json' => '{"status":"OPEN"}',
                'new_values_json' => json_encode(['status' => 'CLOSED', 'run_id' => $run->id], JSON_THROW_ON_ERROR),
                'created_at' => now('UTC'),
            ]);
        });
    }
}
