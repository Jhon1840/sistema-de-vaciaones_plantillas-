<?php

namespace App\Console\Commands;

use App\Services\LeaveCalendarImport;
use App\Services\OperatingCompany;
use Illuminate\Console\Command;

final class ImportLeaveCalendar extends Command
{
    protected $signature = 'leave:calendar-import {path : Path to the XLSX workbook containing Horarios and DiaNoLaboral}';

    protected $description = 'Validate and transactionally import both leave-calendar workbook sheets for the configured operating company; rerunning replaces that company calendar safely.';

    public function handle(LeaveCalendarImport $importer, OperatingCompany $company): int
    {
        $count = $importer->import((string) $this->argument('path'), $company->id());
        $this->info("Imported {$count} holiday entries for the operating company.");

        return self::SUCCESS;
    }
}
