<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminAccess;
use App\Services\AdminAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class BootstrapAdministrativeAccess extends Command
{
    protected $signature = 'access:bootstrap
        {email : Email for the initial administrator}
        {--create : Interactively create an account if it does not exist}';

    protected $description = 'Grant the first administrative role when no eligible administrator exists';

    public function handle(AdminAccess $access, AdminAudit $audit): int
    {
        $email = (string) $this->argument('email');
        $newAccount = null;
        if ($this->option('create') && ! User::query()->where('email', $email)->exists()) {
            if (! $this->input->isInteractive() || $access->hasOtherEligibleAdmin($access->adminRole(), 0)) {
                $this->error('Cree la primera cuenta en una terminal interactiva y solo si no existe un administrador elegible.');

                return self::FAILURE;
            }
            $newAccount = [
                'email' => $email,
                'name' => $this->ask('Nombre de la cuenta'),
                'password' => $this->secret('Contraseña (al menos 12 caracteres)'),
                'password_confirmation' => $this->secret('Repita la contraseña'),
            ];
            $validator = Validator::make($newAccount, [
                'email' => ['required', 'email', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'confirmed', Password::min(12)],
            ]);
            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }
        }

        return DB::transaction(function () use ($access, $audit, $email, $newAccount): int {
            $role = $access->adminRole(lock: true);
            if ($access->hasOtherEligibleAdmin($role, 0)) {
                $this->error('Ya existe un administrador activo y verificado.');

                return self::FAILURE;
            }
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($user === null && $newAccount !== null) {
                $user = new User;
                $user->forceFill([
                    'name' => $newAccount['name'], 'email' => $email, 'password' => $newAccount['password'],
                    'active' => true, 'email_verified_at' => now(),
                ])->save();
            }
            if (! $user?->active || ! $user->hasVerifiedEmail()) {
                $this->error('La cuenta debe existir, estar activa y tener el correo verificado.');

                return self::FAILURE;
            }
            DB::table('role_user')->insertOrIgnore(['role_id' => $role, 'user_id' => $user->id]);
            $audit->record(null, 'user_access', $user->id, 'roles_bootstrapped', ['system_admin' => false], ['system_admin' => true, 'source' => 'local_console']);
            $this->info('Acceso de administrador inicial asignado.');

            return self::SUCCESS;
        });
    }
}
