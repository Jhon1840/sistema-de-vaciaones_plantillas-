<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminAccess
{
    public const ADMIN = 'system-admin';

    public const TALENT_HUMAN = 'talent-human';

    public const TALENT_PERMISSIONS = ['employees.view', 'leave.view', 'leave.create', 'leave.decide'];

    public const LABELS = [
        'employees.view' => 'Consultar empleados',
        'employees.create' => 'Crear empleados',
        'employees.update' => 'Editar empleados',
        'employees.archive' => 'Archivar empleados',
        'employees.sensitive.view' => 'Ver CI, contacto, dirección y salario',
        'employees.sensitive.update' => 'Editar CI, contacto, dirección y salario',
        'employees.audit' => 'Consultar historial de cambios',
        'vacations.view' => 'Consultar vacaciones',
        'vacations.adjust' => 'Ajustar vacaciones',
        'leave.view' => 'Consultar solicitudes de licencias',
        'leave.create' => 'Registrar solicitudes de licencias',
        'leave.decide' => 'Resolver y cancelar solicitudes de licencias',
        'employees.import' => 'Importar empleados',
        'attendance.view' => 'Consultar asistencia',
        'attendance.import' => 'Importar marcaciones de asistencia',
        'attendance.edit' => 'Editar asistencia',
        'payroll.view' => 'Consultar planillas',
        'payroll.import' => 'Cargar planilla inicial',
        'payroll.edit' => 'Editar parámetros y novedades de planillas',
        'payroll.close' => 'Cerrar planillas',
        'payroll.reopen' => 'Reabrir planillas',
        'payroll.report' => 'Descargar informes de planillas',
        'access.manage' => 'Administrar accesos',
    ];

    public function permissions(?User $user): array
    {
        if (! $user?->active || ! $user->hasVerifiedEmail()) {
            return [];
        }

        $roles = DB::table('role_user')->where('user_id', $user->id)
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->leftJoin('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->get(['roles.key', 'role_permissions.permission']);

        if ($roles->contains('key', self::ADMIN)) {
            return array_keys(self::LABELS);
        }

        return array_values(array_intersect(
            array_diff(array_keys(self::LABELS), ['access.manage']),
            $roles->pluck('permission')->all(),
        ));
    }

    public function adminRole(bool $lock = false): int
    {
        return (int) DB::table('roles')->where('key', self::ADMIN)->lockForUpdate($lock)->soleValue('id');
    }

    public function hasOtherEligibleAdmin(int $roleId, int $except): bool
    {
        return DB::table('role_user')->join('users', 'users.id', '=', 'role_user.user_id')
            ->where('role_id', $roleId)->where('users.id', '!=', $except)
            ->where('users.active', true)->whereNotNull('users.email_verified_at')->whereNull('users.deleted_at')->exists();
    }

    /** @return list<int> */
    public function roleIds(User $user): array
    {
        return array_values(DB::table('role_user')->where('user_id', $user->id)->orderBy('role_id')->pluck('role_id')
            ->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @param  list<int>  $before
     * @param  list<int>  $after
     */
    public function syncRoles(User $user, int $adminRole, array $before, array $after, string $field = 'roles'): void
    {
        if (in_array($adminRole, $before, true) && ! in_array($adminRole, $after, true)) {
            $this->ensureAdminRemains($adminRole, $user, $field);
        }
        if ($before === $after) {
            return;
        }

        DB::table('role_user')->where('user_id', $user->id)->whereNotIn('role_id', $after)->delete();
        $added = array_diff($after, $before);
        if ($added !== []) {
            DB::table('role_user')->insert(array_map(fn (int $role): array => ['role_id' => $role, 'user_id' => $user->id], $added));
        }
    }

    public function ensureAdminRemains(int $roleId, User $user, string $field): void
    {
        if ($user->active && $user->hasVerifiedEmail()
            && DB::table('role_user')->where('role_id', $roleId)->where('user_id', $user->id)->exists()
            && ! $this->hasOtherEligibleAdmin($roleId, $user->id)) {
            throw ValidationException::withMessages([$field => 'Debe quedar al menos un administrador activo y verificado.']);
        }
    }
}
