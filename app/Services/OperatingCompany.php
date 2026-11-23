<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class OperatingCompany
{
    public function id(): int
    {
        $id = DB::table('companies')
            ->where('code', config('workforce.company_code'))
            ->where('active', true)
            ->value('id');

        abort_if($id === null, 503, 'La empresa operativa no está disponible.');

        return (int) $id;
    }
}
