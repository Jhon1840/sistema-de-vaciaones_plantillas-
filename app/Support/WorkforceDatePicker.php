<?php

namespace App\Support;

use Filament\Forms\Components\DatePicker;

final class WorkforceDatePicker
{
    public static function make(string $name): DatePicker
    {
        return DatePicker::make($name)
            ->native(false)
            ->locale('es')
            ->displayFormat('d/m/Y')
            ->format('Y-m-d')
            ->firstDayOfWeek(1)
            ->closeOnDateSelection();
    }
}
