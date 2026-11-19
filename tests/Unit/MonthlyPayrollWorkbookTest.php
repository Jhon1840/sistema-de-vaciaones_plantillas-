<?php

namespace Tests\Unit;

use App\Services\MonthlyPayrollWorkbook;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class MonthlyPayrollWorkbookTest extends TestCase
{
    public function test_reads_the_monthly_sheet_without_reformatting_the_source(): void
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'payroll-test-'.bin2hex(random_bytes(12)).'.xlsx';

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('PLANILLA TOTAL');
            $writer->addRow(Row::fromValues(['', 'NOMBRE O RAZON SOCIAL DE LA EMPRESA:']));
            $writer->addRow(Row::fromValues(['', 'Nº', 'SUCURSAL', 'C.I.', '', '', '', 'APELLIDOS Y NOMBRES', '', '', '', '', '', 'FECHA INGRESO']));
            $writer->addRow(Row::fromValues(['', 1, 'SCZ', '00123-1A', '', '', '', 'PÉREZ DE LA CRUZ ANA', '', '', '', '', '', '03/02/2020']));
            $writer->addRow(Row::fromValues(['', 'TOTALES']));
            $writer->addNewSheetAndMakeItCurrent()->setName('BOLETA SCZ');
            $writer->close();
            unset($writer);

            $checksum = hash_file('sha256', $path);
            $rows = (new MonthlyPayrollWorkbook)->read($path);

            self::assertCount(1, $rows);
            self::assertSame(3, $rows[0]['row_number']);
            self::assertSame('SCZ', $rows[0]['branch']);
            self::assertSame('00123-1A', $rows[0]['ci']);
            self::assertSame('PÉREZ DE LA CRUZ ANA', $rows[0]['full_name']);
            self::assertSame('2020-02-03', $rows[0]['hire_date']);
            self::assertSame($checksum, hash_file('sha256', $path));
        } finally {
            gc_collect_cycles();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
