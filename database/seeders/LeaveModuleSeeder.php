<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\AdminAccess;
use App\Services\OperatingCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class LeaveModuleSeeder extends Seeder
{
    private const CATALOG = [
        'vacation' => ['Vacaciones', ['Imprevistas', 'Programadas', 'Colectivas']],
        'permission' => ['Permisos', ['Baja médica por accidente', 'Baja médica por maternidad', 'Baja médica por paternidad', 'Cita médica', 'Comisión de trabajo', 'Conflictos sociales', 'Desastre natural', 'Duelo familiar', 'Permiso personal', 'Permiso por capacitación', 'Trámites administrativos', 'Viaje de trabajo']],
        'absence' => ['Faltas', ['Justificado', 'Sin justificar']],
        'compensation' => ['Compensaciones', ['Apoyo a eventos', 'Trabajo adicional']],
        'day-off' => ['Asuetos', ['Día festivo', 'Cumpleaños', 'Matrimonio']],
    ];

    public function run(OperatingCompany $company): void
    {
        $companyId = $company->id();
        $email = config('workforce.talent_email');
        $password = config('workforce.talent_password');
        DB::transaction(function () use ($companyId, $email, $password): void {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            foreach (self::CATALOG as $code => [$name, $reasons]) {
                $key = ['company_id' => $companyId, 'code' => $code];
                DB::table('leave_request_types')->updateOrInsert($key, ['name' => $name, 'charges_vacation' => $code === 'vacation', 'requires_approval' => true]);
                $type = DB::table('leave_request_types')->where($key)->soleValue('id');
                foreach ($reasons as $reason) {
                    DB::table('leave_reasons')->updateOrInsert(
                        ['request_type_id' => $type, 'code' => Str::slug($reason)],
                        ['name' => $reason, 'active' => true],
                    );
                }
            }

            DB::table('roles')->insertOrIgnore(['key' => AdminAccess::TALENT_HUMAN, 'name' => 'Talento Humano']);
            $role = DB::table('roles')->where('key', AdminAccess::TALENT_HUMAN)->lockForUpdate()->soleValue('id');
            foreach (AdminAccess::TALENT_PERMISSIONS as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $role, 'permission' => $permission]);
            }

            if (! $email) {
                return;
            }
            $user = User::query()->where('email', $email)->first();
            if (! $user) {
                if (Validator::make(['email' => $email, 'password' => $password], ['email' => 'required|email|max:255', 'password' => 'required|string|min:12'])->fails()) {
                    throw new RuntimeException('Configure a valid talent user email and password of at least 12 characters.');
                }
                $user = new User;
                $user->forceFill(['name' => 'Talento Humano', 'email' => $email, 'password' => $password, 'active' => true, 'email_verified_at' => now()])->save();
            } elseif ($user->is_admin || DB::table('role_user')->where('user_id', $user->id)->where('role_id', '!=', $role)->exists()) {
                throw new RuntimeException('Use a dedicated talent user without other roles.');
            }
            DB::table('role_user')->insertOrIgnore(['role_id' => $role, 'user_id' => $user->id]);
        });
    }
}
