<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminTestSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The test administrator can only be seeded in local or testing environments.');
        }

        $admin = User::firstOrNew(['email' => 'admin@example.test']);
        $admin->forceFill([
            'name' => 'Test Administrator',
            'active' => true,
            'email_verified_at' => now(),
            'password' => 'password',
            'is_admin' => true,
        ])->save();
        DB::table('role_user')->insertOrIgnore([
            'role_id' => DB::table('roles')->where('key', 'system-admin')->soleValue('id'),
            'user_id' => $admin->id,
        ]);

        DB::table('companies')->insertOrIgnore([
            'code' => 'DEMO-IMPORT',
            'legal_name' => 'Demo Import Company',
            'trade_name' => 'Demo Import Company',
            'timezone' => 'America/La_Paz',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
