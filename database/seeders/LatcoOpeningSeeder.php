<?php

namespace Database\Seeders;

use App\Services\ExcelDate;
use DateTimeInterface;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;
use ZipArchive;

/** Run explicitly with db:seed --class=LatcoOpeningSeeder, not with the demo seeders. */
final class LatcoOpeningSeeder extends Seeder
{
    private const ROSTER = 'EMPLEADOS LATCO.xlsx';

    private const VACATIONS = 'Saldo de vacaciones.xlsx';

    private const PAYROLL = 'PLANILLA DE SUELDOS DATA PLANA.xlsx';

    private const OPENING_PAYROLL = 'PLANILLA DE SUELDOS DATA PLANA (1).xlsx';

    private const LEGACY_PAYROLL_CHECKSUM = '90da8975f523fa2bc891c8c28484ffd6a99690c73dc4f83bd8842bba96818318';

    private const BRANCHES = [
        'LAPAZ' => 'La Paz', 'SCZ' => 'Santa Cruz', 'SUCRE' => 'Sucre',
        'CBBA' => 'Cochabamba', 'TARIJA' => 'Tarija',
    ];

    public function run(): void
    {
        $this->loadFrom(base_path('resources/excel'));
    }

    public function loadFrom(string $directory): void
    {
        $payrollFile = is_file(rtrim($directory, '/\\').'/'.self::OPENING_PAYROLL) ? self::OPENING_PAYROLL : self::PAYROLL;
        $paths = [];
        $hashes = [];
        foreach ([self::ROSTER, self::VACATIONS, $payrollFile] as $file) {
            $path = rtrim($directory, '/\\').'/'.$file;
            if (! is_readable($path) || ($hash = hash_file('sha256', $path)) === false) {
                throw new RuntimeException("No se puede leer {$file}.");
            }
            $paths[$file] = $path;
            $hashes[] = $hash;
        }
        $fingerprint = hash('sha256', implode(':', $hashes));
        $legacyFingerprint = hash('sha256', implode(':', [$hashes[0], $hashes[1], self::LEGACY_PAYROLL_CHECKSUM]));

        $employees = $this->read($paths[self::ROSTER], [
            0 => 'Codigo Empleado', 1 => 'NOMBRE COMPLETO', 2 => 'SEXO', 3 => 'CARGO', 4 => 'CI',
            5 => 'TELEFONO', 6 => 'CORREO', 7 => 'SALARIO', 8 => 'DIRECCION', 9 => 'CIUDAD',
        ]);
        $vacations = $this->read($paths[self::VACATIONS], [0 => 'CODIGO DE EMPLEADO', 2 => 'GESTION', 3 => 'FECHA DE INGRESO', 4 => 'SALDO']);
        $payroll = $this->read($paths[$payrollFile], [1 => 'CODIGO DE EMPLEADO', 14 => 'FECHA INGRESO'], allowUncodedRows: true,
            optionalHeadings: [9 => 'NAC.', 10 => 'FECHA DE NACIM.']);

        if ($employees === [] || $vacations === [] || $payroll === []
            || array_diff_key($vacations, $employees) !== [] || array_diff_key($payroll, $employees) !== []) {
            throw new RuntimeException('La carga inicial necesita un padrón y planillas sin códigos ajenos al padrón.');
        }

        DB::transaction(function () use ($employees, $vacations, $payroll, $fingerprint, $legacyFingerprint): void {
            DB::table('companies')->insertOrIgnore(['code' => 'LATCO', 'legal_name' => 'LATCO']);
            $company = DB::table('companies')->where('code', 'LATCO')->lockForUpdate()->first();
            $existing = DB::table('employees as e')
                ->leftJoin('employee_opening_roster as r', 'r.employee_id', '=', 'e.id')
                ->whereIn('e.employee_code', array_keys($employees))
                ->get(['e.company_id', 'r.source_fingerprint']);

            if ($existing->isNotEmpty()) {
                if ($existing->count() === count($employees) && $existing->every(
                    fn (object $row): bool => (int) $row->company_id === (int) $company->id
                        && in_array($row->source_fingerprint, [$fingerprint, $legacyFingerprint], true)
                )) {
                    $this->restoreProfiles((int) $company->id, $fingerprint);
                    if ($fingerprint !== $legacyFingerprint) {
                        $this->restoreProfiles((int) $company->id, $legacyFingerprint);
                    }
                    $this->command?->info('La carga inicial de LATCO ya fue aplicada.');

                    return;
                }

                throw new RuntimeException('Existen códigos de empleado ya registrados. No se sobrescribió ningún dato.');
            }

            $branches = [];
            foreach (self::BRANCHES as $code => $name) {
                $branches[$code] = $this->catalogId('branches',
                    ['company_id' => $company->id, 'code' => $code], ['name' => $name]
                );
            }

            $now = now('UTC');
            $postedOn = $now->copy()->setTimezone('America/La_Paz')->toDateString();
            foreach ($employees as $code => [$rowNumber, $row]) {
                $location = self::ROSTER.":{$rowNumber}";
                $fullName = $this->requiredText($row[1], $location);
                $position = $this->requiredText($row[3], $location);
                $branch = $branches[$this->requiredText($row[9], $location)]
                    ?? throw new RuntimeException("Sucursal no reconocida en {$location}.");
                $positionId = $this->catalogId('positions',
                    ['company_id' => $company->id, 'name' => $position],
                    ['code' => 'LATCO-'.substr(hash('sha256', $position), 0, 24)]
                );

                // These sheets give a hire date but no independent seniority date.
                $date = $vacations[$code][1][3] ?? $payroll[$code][1][14] ?? null;
                $parts = preg_split('/\s+/u', $fullName);
                if (count($parts) < 2) {
                    throw new RuntimeException("Nombre incompleto en {$location}.");
                }
                $firstSurname = array_shift($parts);
                $secondSurname = count($parts) > 1 ? array_shift($parts) : null;
                $firstName = array_shift($parts);
                $employeeId = DB::table('employees')->insertGetId([
                    'company_id' => $company->id, 'employee_code' => (string) $code,
                    'document_type' => 'CI', 'identity_document' => $this->requiredText($row[4], $location),
                    'first_surname' => $firstSurname, 'second_surname' => $secondSurname,
                    'first_name' => $firstName, 'middle_name' => $parts === [] ? null : implode(' ', $parts),
                    'hire_date' => $date, 'seniority_date' => $date, 'status' => 'ACTIVE',
                    'nationality' => ($payroll[$code][1][9] ?? null) ?: null,
                    'date_of_birth' => ($payroll[$code][1][10] ?? null) ?: null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('employee_opening_roster')->insert([
                    'employee_id' => $employeeId, 'branch_id' => $branch, 'position_id' => $positionId,
                    'full_name' => $fullName, 'sex' => $this->requiredText($row[2], $location),
                    'phone' => $this->requiredText($row[5], $location), 'email' => $this->requiredText($row[6], $location),
                    'address' => $this->requiredText($row[8], $location),
                    'reported_salary' => $this->decimal($row[7], $location),
                    'source_fingerprint' => $fingerprint,
                ]);

                if (isset($vacations[$code])) {
                    [$vacationRow, $vacation] = $vacations[$code];
                    $source = self::VACATIONS.':'.$vacationRow;
                    DB::table('vacation_ledger')->insert([
                        'employee_id' => $employeeId, 'entry_date' => $postedOn, 'recorded_at' => $now,
                        'entry_type' => 'OPENING_BALANCE', 'delta_days' => $this->decimal($vacation[4], $source),
                        'source_key' => "latco:opening-vacation:{$code}",
                        'note' => $source.' — Gestión '.$this->requiredText($vacation[2], $source),
                    ]);
                }
            }

            $this->restoreProfiles((int) $company->id, $fingerprint);
        });
    }

    private function restoreProfiles(int $companyId, string $fingerprint): void
    {
        if (! Schema::hasTable('employee_profiles')) {
            return;
        }

        $columns = ['employee_id', 'branch_id', 'position_id', 'full_name', 'sex', 'phone', 'email', 'address', 'reported_salary'];
        DB::table('employee_profiles')->insertOrIgnoreUsing(
            $columns,
            DB::table('employee_opening_roster as roster')
                ->join('employees', 'employees.id', '=', 'roster.employee_id')
                ->where('employees.company_id', $companyId)
                ->where('roster.source_fingerprint', $fingerprint)
                ->select(array_map(fn (string $column): string => 'roster.'.$column, $columns)),
        );
    }

    private function catalogId(string $table, array $key, array $values): int
    {
        return DB::table($table)->where($key)->value('id') ?? DB::table($table)->insertGetId($key + $values);
    }

    private function read(string $path, array $headings, bool $allowUncodedRows = false, array $optionalHeadings = []): array
    {
        $headings += $optionalHeadings;
        $file = basename($path);
        $uncached = $this->uncachedFormulas($path);
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $reader->open($path);
        $rows = [];
        $checkedHeaders = false;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = $row->getCells();
                    $codeCell = $cells[array_key_first($headings)] ?? null;
                    if ($number !== 1 && ($codeCell?->getValue() === null || $codeCell->getValue() === '')) {
                        if ($allowUncodedRows || $row->isEmpty()) {
                            continue;
                        }
                        throw new RuntimeException("Falta el código de empleado en {$file}:{$number}.");
                    }

                    $values = [];
                    foreach ($headings as $index => $expected) {
                        $cell = $cells[$index] ?? null;
                        $coordinate = chr(65 + $index).$number;
                        if ($cell instanceof FormulaCell) {
                            $values[$index] = $cell->getComputedValue();
                            if (isset($uncached[$coordinate]) || $values[$index] === null) {
                                throw new RuntimeException("Fórmula sin resultado guardado en {$file}:{$coordinate}.");
                            }
                        } else {
                            $values[$index] = $cell?->getValue();
                        }
                        if ($number === 1 && $values[$index] !== $expected) {
                            if (isset($optionalHeadings[$index])) {
                                unset($headings[$index], $values[$index]);

                                continue;
                            }
                            throw new RuntimeException("Encabezado inesperado en {$file}:{$coordinate}.");
                        }
                        if ($number !== 1 && (in_array($expected, ['FECHA DE INGRESO', 'FECHA INGRESO'], true)
                            || ($expected === 'FECHA DE NACIM.' && $values[$index] !== null && $values[$index] !== ''))) {
                            $values[$index] = $this->date($values[$index], $options->SHOULD_USE_1904_DATES, "{$file}:{$coordinate}");
                        }
                    }
                    if ($number === 1) {
                        $checkedHeaders = true;

                        continue;
                    }
                    $code = $this->requiredText(reset($values), "{$file}:{$number}");
                    if (! preg_match('/\A[0-9]{1,40}\z/', $code) || isset($rows[$code])) {
                        throw new RuntimeException("Código de empleado inválido o repetido en {$file}:{$number}.");
                    }
                    $rows[$code] = [$number, $values];
                }
                break;
            }
        } finally {
            $reader->close();
        }
        if (! $checkedHeaders) {
            throw new RuntimeException("No se encontraron encabezados en {$file}.");
        }

        return $rows;
    }

    private function uncachedFormulas(string $path): array
    {
        // OpenSpout can coerce an absent numeric cache to zero. Check the XML before trusting it.
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Archivo XLSX inválido: '.basename($path));
        }
        try {
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $document = new DOMDocument;
            if ($xml === false || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('No se pudo leer la hoja de '.basename($path));
            }
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $coordinates = [];
            foreach ($xpath->query('//x:c[x:f][not(x:v) or normalize-space(x:v) = ""]') as $cell) {
                $coordinates[$cell->getAttribute('r')] = true;
            }

            return $coordinates;
        } finally {
            $zip->close();
        }
    }

    private function requiredText(mixed $value, string $location): string
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value)) || trim((string) $value) === '') {
            throw new RuntimeException("Dato obligatorio faltante en {$location}.");
        }

        return trim((string) $value);
    }

    private function date(mixed $value, bool $uses1904Dates, string $location): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_int($value) && ($date = ExcelDate::fromSerial($value, $uses1904Dates)) !== null) {
            return $date;
        }

        throw new RuntimeException("Fecha de Excel inválida en {$location}.");
    }

    private function decimal(mixed $value, string $location): string
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || abs((float) $value - round((float) $value, 2)) > 0.0000001) {
            throw new RuntimeException("Valor decimal inválido en {$location}.");
        }

        return number_format((float) $value, 2, '.', '');
    }
}
