<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $company = DB::table('companies')->where('code', 'LATCO')->lockForUpdate()->value('id');
            $policy = DB::table('leave_policies')->where('company_id', $company)
                ->where('code', 'BO-ANNIVERSARY')->value('id');
            if (! $policy) {
                return;
            }

            $tiers = DB::table('vacation_entitlement_tiers')->where('policy_id', $policy)->whereNull('effective_to');
            $from = (clone $tiers)->min('effective_from') ?? '2026-11-01';
            $ids = [];
            foreach ([[1, 5, 15], [6, 10, 20], [11, null, 30]] as [$min, $max, $days]) {
                $bounds = ['min_completed_years' => $min, 'max_completed_years' => $max];
                $tier = (clone $tiers)->where('annual_days', $days)->first();
                if ($tier) {
                    (clone $tiers)->where('id', $tier->id)->update($bounds);
                    $ids[$days] = $tier->id;
                } else {
                    $ids[$days] = DB::table('vacation_entitlement_tiers')->insertGetId($bounds + [
                        'policy_id' => $policy, 'annual_days' => $days, 'effective_from' => $from,
                    ]);
                }
            }

            $grants = DB::table('vacation_grants')->where('policy_id', $policy)
                ->whereIn('completed_service_years', [5, 10])->lockForUpdate()->get();
            foreach ($grants as $grant) {
                [$old, $days] = $grant->completed_service_years === 5 ? [20, 15] : [30, 20];
                if ((float) $grant->days_awarded !== (float) $old) {
                    continue;
                }

                $original = DB::table('vacation_ledger')->where('grant_id', $grant->id)
                    ->where('employee_id', $grant->employee_id)->where('entry_type', 'ANNIVERSARY_GRANT')
                    ->where('delta_days', $old)->where('entry_date', $grant->anniversary_date)->sole();
                if (DB::table('vacation_ledger')->where('reversed_entry_id', $original->id)->exists()) {
                    throw new RuntimeException("Revisar reversión del movimiento {$original->id} antes de corregir.");
                }

                DB::table('vacation_ledger')->insert([
                    'employee_id' => $grant->employee_id, 'grant_id' => $grant->id,
                    'entry_date' => $grant->anniversary_date, 'recorded_at' => now('UTC'),
                    'entry_type' => 'ANNIVERSARY_CORRECTION', 'delta_days' => $days - $old,
                    'source_key' => "vacation-tier-correction:{$grant->id}",
                    'note' => "Aniversario {$grant->completed_service_years}: de {$old} a {$days} días.",
                ]);
                DB::table('vacation_grants')->where('id', $grant->id)
                    ->update(['days_awarded' => $days, 'policy_tier_id' => $ids[$days]]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La corrección de saldos requiere una reversión contable explícita.');
    }
};
