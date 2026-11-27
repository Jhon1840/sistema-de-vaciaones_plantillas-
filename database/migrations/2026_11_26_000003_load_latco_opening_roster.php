<?php

use Database\Seeders\LatcoOpeningSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $directory = base_path('resources/excel');
        if (! app()->environment('production') && ! is_file($directory.'/EMPLEADOS LATCO.xlsx')) {
            return;
        }

        app(LatcoOpeningSeeder::class)->loadFrom($directory);
    }

    public function down(): void
    {
        // Preserve employee records and vacation balances.
    }
};
