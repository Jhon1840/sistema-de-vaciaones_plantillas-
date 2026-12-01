<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->rename('Superadministrador');
    }

    public function down(): void
    {
        $this->rename('Administrador del sistema');
    }

    private function rename(string $name): void
    {
        $existing = DB::table('roles')->where('name', $name)->where('key', '!=', 'system-admin')->first();

        if ($existing) {
            $suffix = 1;
            do {
                $customName = "$name (personalizado $suffix)";
                $suffix++;
            } while (DB::table('roles')->where('name', $customName)->exists());

            DB::table('roles')->where('id', $existing->id)->update(['name' => $customName]);
        }

        DB::table('roles')->where('key', 'system-admin')->update(['name' => $name]);
    }
};
