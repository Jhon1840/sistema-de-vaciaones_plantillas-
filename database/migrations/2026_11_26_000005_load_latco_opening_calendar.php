<?php

use App\Services\LeaveCalendarImport;
use App\Services\OperatingCompany;
use Database\Seeders\LeaveModuleSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $path = base_path('resources/excel/HORARIO Y FERIADOS POR SUCURSAL.xlsx');
        if (! app()->environment('production') && ! is_file($path)) {
            return;
        }

        $company = app(OperatingCompany::class);
        app(LeaveCalendarImport::class)->import($path, $company->id());
        app(LeaveModuleSeeder::class)->run($company);
    }

    public function down(): void
    {
        // Preserve imported calendars and the leave catalogue.
    }
};
