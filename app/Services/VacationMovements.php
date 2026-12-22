<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class VacationMovements
{
    public static function query(): Builder
    {
        // Show the corrected award once, before filtering and paginating the history.
        return DB::table('vacation_ledger as l')
            ->leftJoin('users as actor', 'actor.id', 'l.actor_user_id')
            ->leftJoin('vacation_grants as g', fn ($join) => $join->on('g.id', 'l.grant_id')
                ->on('g.employee_id', 'l.employee_id')->where('l.entry_type', 'ANNIVERSARY_GRANT'))
            ->where('l.entry_type', '<>', 'ANNIVERSARY_CORRECTION')
            ->select(['l.id', 'l.employee_id', 'l.entry_date', 'l.request_id'])
            ->selectRaw("case when l.entry_type in ('ANNIVERSARY_GRANT', 'OPENING_BALANCE') or l.import_row_id is not null
                then 'Sistema' else coalesce(actor.name, 'Sin registrar') end as actor_name")
            ->selectRaw("case when l.entry_type = 'ANNIVERSARY_GRANT' then 'Vacacion anual' else l.entry_type end as entry_type")
            ->selectRaw('coalesce(g.days_awarded, l.delta_days) as delta_days')
            ->selectRaw("case when l.entry_type <> 'ANNIVERSARY_GRANT' then l.note end as note");
    }
}
