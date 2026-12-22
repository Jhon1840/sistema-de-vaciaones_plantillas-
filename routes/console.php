<?php

use App\Services\OperatingCompany;
use App\Services\VacationAccrual;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('vacations:accrue', function (OperatingCompany $company, VacationAccrual $accrual) {
    $this->info('Aniversarios acreditados: '.$accrual->run($company->id()));
})->purpose('Acreditar vacaciones por aniversarios cumplidos');

Schedule::command('vacations:accrue')->hourly();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('vacations:grant-anniversaries --other-companies')
    ->dailyAt('00:15')->timezone('America/La_Paz');
