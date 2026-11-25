<?php

namespace Tests\Unit;

use App\Services\MonthlyPayrollWorkbook;
use App\Services\PayrollExcelOpeningView;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class MonthlyPayrollWorkbookTest extends TestCase
{
    public function test_download_view_opens_at_a1_without_changing_styles_or_formula(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'payroll-view-test-');
        self::assertIsString($source);
        $copy = null;
        $worksheet = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0" topLeftCell="I1"/></sheetViews>'
            .'<sheetData><row r="1"><c r="B1" s="1"><f>SUM(1,2)</f><v>3</v></c></row></sheetData></worksheet>';

        try {
            $zip = new ZipArchive;
            self::assertTrue($zip->open($source, ZipArchive::OVERWRITE));
            $zip->addFromString('xl/worksheets/sheet1.xml', $worksheet);
            $zip->addFromString('xl/styles.xml', '<styleSheet/>');
            $zip->close();
            $original = hash_file('sha256', $source);

            $copy = (new PayrollExcelOpeningView)->prepare($source);
            self::assertIsString($copy);
            self::assertTrue($zip->open($copy, ZipArchive::RDONLY));
            $updated = $zip->getFromName('xl/worksheets/sheet1.xml');
            self::assertIsString($updated);
            self::assertSame(str_replace('topLeftCell="I1"', 'topLeftCell="A1"', $worksheet), $updated);
            self::assertSame('<styleSheet/>', $zip->getFromName('xl/styles.xml'));
            $zip->close();
            self::assertSame($original, hash_file('sha256', $source));
        } finally {
            if ($copy !== null) {
                unlink($copy);
            }
            unlink($source);
        }
    }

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
            ['sheet' => $sheet, 'rows' => $rows] = (new MonthlyPayrollWorkbook)->read($path);

            self::assertSame('PLANILLA TOTAL', $sheet);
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
