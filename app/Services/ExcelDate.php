<?php

namespace App\Services;

use DateTimeImmutable;

final class ExcelDate
{
    public static function fromSerial(int $value, bool $uses1904Dates): ?string
    {
        if ($value < ($uses1904Dates ? 0 : 1) || $value > ($uses1904Dates ? 2957003 - 1462 : 2957003) || (! $uses1904Dates && $value === 60)) {
            return null;
        }

        $start = $uses1904Dates ? '1904-01-01' : ($value < 60 ? '1899-12-31' : '1899-12-30');

        return (new DateTimeImmutable($start))->modify("+{$value} days")->format('Y-m-d');
    }
}
