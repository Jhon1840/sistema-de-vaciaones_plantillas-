<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminAccess;
use App\Services\AdminAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AccessController extends Controller
{
    public function index(): View
    {
        $grants = DB::table('role_permissions')->orderBy('permission')->get()->groupBy('role_id');
        $memberships = DB::table('role_user')->orderBy('role_id')->get()->groupBy('user_id');
        $roles = DB::table('roles')->orderBy('name')->get()->map(
            fn ($role) => [...(array) $role, 'permissions' => $grants->get($role->id, collect())->pluck('permission')],
        );
        $users = DB::table('users')->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'email', 'active', 'email_verified_at'])
            ->through(fn ($user) => [...(array) $user, 'roles' => $memberships->get($user->id, collect())->pluck('role_id')]);

        return view('admin.access', [
            'roles' => $roles,
            'users' => $users,
            'permissions' => array_diff_key(AdminAccess::LABELS, ['access.manage' => true]),
        ]);
    }

    public function save(Request $request, AdminAccess $access, AdminAudit $audit, ?int $role = null): RedirectResponse
    {
        DB::transaction(function () use ($request, $access, $audit, $role): void {
            $admin = $access->adminRole(lock: true);
            Gate::authorize('access.manage');
            abort_if($role === $admin, 403);
            if ($request->boolean('permissions_present')) {
                $request->mergeIfMissing(['permissions' => []]);
            }
            $data = $request->validate([
                'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role)],
                'permissions' => ['present', 'array'],
                'permissions.*' => ['distinct', Rule::in(array_diff(array_keys(AdminAccess::LABELS), ['access.manage']))],
            ]);
            sort($data['permissions']);
            $before = null;
            if ($role !== null) {
                $existing = DB::table('roles')->find($role);
                abort_unless($existing, 404);
                abort_if($existing->key === AdminAccess::TALENT_HUMAN, 403);
                $before = ['name' => $existing->name, 'permissions' => DB::table('role_permissions')->where('role_id', $role)->orderBy('permission')->pluck('permission')->all()];
                DB::table('roles')->where('id', $role)->update(['name' => $data['name']]);
                DB::table('role_permissions')->where('role_id', $role)->delete();
            } else {
                $role = DB::table('roles')->insertGetId(['key' => (string) Str::uuid(), 'name' => $data['name']]);
            }
            foreach ($data['permissions'] as $permission) {
                DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => $permission]);
            }
            $audit->record($request->user()->id, 'role', $role, $before === null ? 'created' : 'updated', $before, $data);
        });

        return to_route('admin.access.index')->with('success', 'Rol guardado.');
    }

    public function assign(Request $request, User $user, AdminAccess $access, AdminAudit $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $user, $access, $audit): void {
            $admin = $access->adminRole(lock: true);
            Gate::authorize('access.manage');
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($request->boolean('roles_present')) {
                $request->mergeIfMissing(['roles' => []]);
            }
            $data = $request->validate(['roles' => ['present', 'array'], 'roles.*' => ['integer', 'distinct', Rule::exists('roles', 'id')]]);
            $before = DB::table('role_user')->where('user_id', $user->id)->orderBy('role_id')->pluck('role_id')->map(fn ($id) => (int) $id)->all();
            $after = array_map('intval', $data['roles']);
            sort($after, SORT_NUMERIC);
            if (in_array($admin, $before, true) && ! in_array($admin, $after, true) && ! $access->hasOtherEligibleAdmin($admin, $user->id)) {
                throw ValidationException::withMessages(['roles' => 'Debe quedar al menos un administrador activo y verificado.']);
            }
            DB::table('role_user')->where('user_id', $user->id)->delete();
            foreach ($after as $role) {
                DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $user->id]);
            }
            $audit->record($request->user()->id, 'user_access', $user->id, 'roles_changed', ['roles' => $before], ['roles' => $after]);
        });

        return to_route('admin.access.index')->with('success', 'Accesos actualizados.');
    }
}
