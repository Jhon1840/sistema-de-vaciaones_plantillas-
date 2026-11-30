<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminAccess;
use App\Services\AdminAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UserAccountController extends Controller
{
    private const MAX_PASSWORD_BYTES = 72;

    public function index(): View
    {
        $accounts = User::query()->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'email', 'active', 'email_verified_at']);
        $rolesByAccount = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->whereIn('role_user.user_id', $accounts->getCollection()->pluck('id')->all())
            ->orderBy('roles.name')->get(['role_user.user_id', 'roles.name'])->groupBy('user_id');

        return view('admin.accounts.index', compact('accounts', 'rolesByAccount'));
    }

    public function form(AdminAccess $access, ?User $account = null): View
    {
        return view('admin.accounts.form', [
            'account' => $account,
            'roles' => DB::table('roles')->orderBy('name')->pluck('name', 'id'),
            'assignedRoles' => $account === null ? [] : $access->roleIds($account),
            'passwordRules' => Password::default()->appliedRules(),
            'maxPasswordBytes' => self::MAX_PASSWORD_BYTES,
        ]);
    }

    public function save(Request $request, AdminAccess $access, AdminAudit $audit, ?User $account = null): RedirectResponse
    {
        $creating = $account === null;
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower($email)]);
        }
        if (! $creating && $request->boolean('roles_present')) {
            $request->mergeIfMissing(['roles' => []]);
        }

        DB::transaction(function () use ($request, $access, $audit, $account, $creating): void {
            $admin = $access->adminRole(lock: true);
            Gate::authorize('access.manage');
            $account = $account === null ? new User : User::query()->lockForUpdate()->findOrFail($account->id);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:150'],
                'email' => ['bail', 'required', 'email', 'max:200', function (string $attribute, string $value, \Closure $fail) use ($account): void {
                    if (User::query()->whereRaw('lower(email) = ?', [$value])->whereKeyNot($account->id ?? 0)->exists()) {
                        $fail('Ese correo electrónico ya está registrado.');
                    }
                }],
                'password' => ['bail', $creating ? 'required' : 'nullable', 'string', 'confirmed', Password::default(), function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > self::MAX_PASSWORD_BYTES || str_contains($value, "\0")) {
                        $fail('La contraseña admite hasta '.self::MAX_PASSWORD_BYTES.' bytes y debe contener caracteres válidos.');
                    }
                }],
                'roles' => $creating ? ['required', 'array', 'size:1'] : ['present', 'array'],
                'roles.*' => ['integer', 'distinct', Rule::exists('roles', 'id')],
            ], ['roles.size' => 'Selecciona un rol para la cuenta.'], [
                'name' => 'nombre', 'email' => 'correo electrónico', 'password' => 'contraseña', 'roles' => 'rol', 'roles.*' => 'rol',
            ]);

            $beforeRoles = $creating ? [] : $access->roleIds($account);
            $roles = array_map('intval', array_values($data['roles']));
            sort($roles, SORT_NUMERIC);
            $before = $creating ? null : ['name' => $account->name, 'email' => $account->email, 'roles' => $beforeRoles];
            $passwordChanged = isset($data['password']);
            $emailChanged = $account->email !== $data['email'];

            if ($creating) {
                $account->active = true;
            } elseif ($passwordChanged || $emailChanged) {
                PasswordBroker::deleteToken($account);
                $account->remember_token = null;
                $this->revokeSessions($account, $request->user()->id === $account->id ? $request->session()->getId() : null);
            }
            if ($emailChanged) {
                $account->forceFill(['email_verified_at' => now()]);
            }
            if ($passwordChanged) {
                $account->password = Hash::make($data['password']);
            }
            $account->fill(['name' => $data['name'], 'email' => $data['email']])->save();
            $access->syncRoles($account, $admin, $beforeRoles, $roles);

            $after = ['name' => $account->name, 'email' => $account->email, 'roles' => $roles];
            if (! $creating && $passwordChanged) {
                $after['password_changed'] = true;
            }
            $audit->record($request->user()->id, 'user_access', $account->id, $creating ? 'created' : 'updated', $before, $after);
        });

        return to_route(Gate::allows('access.manage') ? 'admin.accounts.index' : 'dashboard')
            ->with('success', $creating ? 'Cuenta creada.' : 'Cuenta actualizada.');
    }

    public function destroy(Request $request, User $account, AdminAccess $access, AdminAudit $audit): RedirectResponse
    {
        $actor = $request->user()->id;
        DB::transaction(function () use ($actor, $account, $access, $audit): void {
            $admin = $access->adminRole(lock: true);
            Gate::authorize('access.manage');
            $account = User::query()->lockForUpdate()->findOrFail($account->id);
            $roles = $access->roleIds($account);
            $access->syncRoles($account, $admin, $roles, [], 'account');
            $audit->record($actor, 'user_access', $account->id, 'deleted', [
                'name' => $account->name, 'email' => $account->email, 'roles' => $roles,
            ], null);
            PasswordBroker::deleteToken($account);
            $this->revokeSessions($account);
            $account->passkeys()->delete();
            $account->forceFill([
                'active' => false, 'is_admin' => false, 'email_verified_at' => null,
                'email' => Str::uuid().'@deleted.invalid', 'password' => Hash::make(Str::random(48)),
                'remember_token' => null, 'two_factor_secret' => null,
                'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
            ])->save();
            $account->delete();
        });

        if ($actor === $account->id) {
            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('status', 'Cuenta eliminada.');
        }

        return to_route('admin.accounts.index')->with('success', 'Cuenta eliminada.');
    }

    private function revokeSessions(User $account, ?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $account->id)
                ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))->delete();
        }
    }
}
