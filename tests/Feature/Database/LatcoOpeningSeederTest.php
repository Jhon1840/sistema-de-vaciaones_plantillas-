<?php

namespace Tests\Feature\Database;

use Database\Seeders\LatcoOpeningSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class LatcoOpeningSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $workbooks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workbooks = sys_get_temp_dir().'/latco-opening-'.bin2hex(random_bytes(12));
        mkdir($this->workbooks);
    }

    protected function tearDown(): void
    {
        if (isset($this->workbooks)) {
            File::deleteDirectory($this->workbooks);
        }

        parent::tearDown();
    }

    public function test_loads_roster_and_only_the_supplied_opening_balances_once(): void
    {
        $this->writeWorkbooks(withCachedResult: true);
        $seeder = new LatcoOpeningSeeder;
        $seeder->loadFrom($this->workbooks);

        $this->assertDatabaseCount('employee_profiles', 3);
        $employee = DB::table('employees')->where('employee_code', '009')->first();
        $edited = DB::table('employees')->where('employee_code', '043')->value('id');
        DB::table('employee_profiles')->where('employee_id', $employee->id)->delete();
        DB::table('employee_profiles')->where('employee_id', $edited)->update(['phone' => '555']);

        $seeder->loadFrom($this->workbooks);

        $this->assertDatabaseCount('employees', 3);
        $this->assertDatabaseCount('branches', 5);
        $this->assertDatabaseCount('employee_opening_roster', 3);
        $this->assertDatabaseCount('employee_profiles', 3);
        $this->assertDatabaseCount('vacation_ledger', 1);
        $this->assertDatabaseHas('employees', [
            'employee_code' => '009', 'first_name' => 'ALEX', 'first_surname' => 'REYES',
            'identity_document' => '1111111', 'hire_date' => '2020-01-02', 'seniority_date' => '2020-01-02',
        ]);
        $this->assertDatabaseHas('employees', [
            'employee_code' => '043', 'identity_document' => '1111111', 'hire_date' => '2021-02-03',
        ]);
        $this->assertDatabaseHas('employees', ['employee_code' => '075', 'hire_date' => null, 'seniority_date' => null]);
        $this->assertDatabaseHas('employee_opening_roster', [
            'employee_id' => $employee->id, 'full_name' => 'REYES TORRES ALEX LUIS', 'reported_salary' => 1234.5,
        ]);
        $this->assertDatabaseHas('employee_profiles', [
            'employee_id' => $employee->id, 'full_name' => 'REYES TORRES ALEX LUIS', 'reported_salary' => 1234.5,
        ]);
        $this->assertDatabaseHas('employee_profiles', ['employee_id' => $edited, 'phone' => '555']);
        $this->assertDatabaseHas('vacation_ledger', [
            'employee_id' => $employee->id, 'entry_type' => 'OPENING_BALANCE', 'delta_days' => -2.5,
        ]);
    }

    public function test_a_formula_without_a_saved_result_fails_without_loading_employees(): void
    {
        $this->writeWorkbooks(withCachedResult: false);

        try {
            (new LatcoOpeningSeeder)->loadFrom($this->workbooks);
            $this->fail('An uncached formula must stop the opening load.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('E2', $exception->getMessage());
        }

        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('vacation_ledger', 0);
    }

    private function writeWorkbooks(bool $withCachedResult): void
    {
        $this->write('EMPLEADOS LATCO.xlsx', [
            ['Codigo Empleado', 'NOMBRE COMPLETO', 'SEXO', 'CARGO', 'CI', 'TELEFONO', 'CORREO', 'SALARIO', 'DIRECCION', 'CIUDAD'],
            ['009', 'REYES TORRES ALEX LUIS', 'M', 'ANALISTA', '1111111', '123', 'alex@example.test', 1234.5, 'Address', 'SCZ'],
            ['043', 'REYES TORRES ANA', 'F', 'ANALISTA', '1111111', '124', 'ana@example.test', 1234.5, 'Address', 'LAPAZ'],
            ['075', 'REYES TORRES LUIS', 'M', 'ANALISTA', '1111111', '125', 'luis@example.test', 1234.5, 'Address', 'TARIJA'],
        ]);
        $vacations = 'Saldo de vacaciones.xlsx';
        $this->write($vacations, [
            ['CODIGO DE EMPLEADO', 'NOMBRE', 'GESTION', 'FECHA DE INGRESO', 'SALDO'],
            ['009', 'A DIFFERENT NAME', '2025 - 2026', new DateTimeImmutable('2020-01-02'), '=-2-0.5'],
        ]);
        $this->write('PLANILLA DE SUELDOS DATA PLANA.xlsx', [
            ['Nº', 'CODIGO DE EMPLEADO', ...array_fill(0, 12, ''), 'FECHA INGRESO'],
            [1, '009', ...array_fill(0, 12, ''), new DateTimeImmutable('2019-01-01')],
            [2, '043', ...array_fill(0, 12, ''), 44230],
        ]);

        if ($withCachedResult) {
            $zip = new ZipArchive;
            $zip->open($this->workbooks.'/'.$vacations);
            $entry = 'xl/worksheets/sheet1.xml';
            $xml = $zip->getFromName($entry);
            $zip->addFromString($entry, str_replace('</f></c>', '</f><v>-2.5</v></c>', $xml));
            $zip->close();
        }
    }

    private function write(string $name, array $rows): void
    {
        $writer = new Writer;
        $writer->openToFile($this->workbooks.'/'.$name);
        foreach ($rows as $values) {
            $row = Row::fromValues($values);
            foreach ($values as $index => $value) {
                if ($value instanceof DateTimeImmutable) {
                    $row->setCellAtIndex(Cell::fromValue($value, (new Style)->setFormat('yyyy-mm-dd')), $index);
                } elseif ($value === '=-2-0.5') {
                    $row->setCellAtIndex(new FormulaCell($value, null), $index);
                }
            }
            $writer->addRow($row);
        }
        $writer->close();
    }
}
