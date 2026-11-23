<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class AdminAudit
{
    public function record(?int $actor, string $entity, int $id, string $action, ?array $before, ?array $after): void
    {
        if ($before === $after) {
            return;
        }

        DB::table('audit_logs')->insert([
            'actor_user_id' => $actor,
            'entity_type' => $entity,
            'entity_id' => $id,
            'action' => $action,
            'old_values_json' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_values_json' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now('UTC'),
        ]);
    }
}
