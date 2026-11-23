<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\AdminTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class EmployeeImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_non_admin_cannot_open_employee_import_page(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get('/admin/employees/import')
            ->assertForbidden();
    }

    public function test_admin_privilege_is_not_mass_assignable(): void
    {
        $user = User::factory()->create();
        $user->fill(['is_admin' => true])->save();

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_admin_can_open_import_page(): void
    {
        $companyId = $this->company();
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/employees/import')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/EmployeesImport')
                ->missing('companies'));
    }

    public function test_admin_can_download_template(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/employees/import/template')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_admin_imports_employees_and_keeps_private_source_and_audit_trail(): void
    {
        Storage::fake('local');
        $companyId = $this->company();
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->admin();
        $file = $this->workbook([[
            'EMP-001', 'CI', '1234567', '1A', 'Ana', null, 'Lopez', 'Garcia', null,
            '1990-03-05', '2020-02-01', '2020-02-01', null, 'ACTIVE',
        ]]);

        $this->actingAs($admin)
            ->post('/admin/employees/import', ['file' => $file])
            ->assertRedirect('/admin/employees/import');

        $this->assertDatabaseHas('employees', [
            'company_id' => $companyId,
            'employee_code' => 'EMP-001',
            'identity_document' => '1234567',
            'first_name' => 'Ana',
            'first_surname' => 'Lopez',
            'status' => 'ACTIVE',
        ]);
        $batch = DB::table('import_batches')->where('import_type', 'EMPLOYEE')->sole();
        $this->assertSame('COMMITTED', $batch->status);
        $this->assertSame(1, $batch->total_rows);
        $this->assertSame(1, $batch->accepted_rows);
        $this->assertStringStartsWith('employee-imports/', $batch->storage_path);
        Storage::disk('local')->assertExists($batch->storage_path);
        $this->assertDatabaseHas('import_rows', [
            'batch_id' => $batch->id,
            'row_number' => 2,
            'external_key' => 'EMP-001',
            'status' => 'IMPORTED',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'entity_type' => 'import_batch',
            'entity_id' => $batch->id,
            'action' => 'employee_imported',
        ]);
    }

    public function test_import_rejects_client_selected_company(): void
    {
        Storage::fake('local');
        $companyId = $this->company();
        DB::table('companies')->insertGetId([
            'code' => 'OTHER',
            'legal_name' => 'Other company',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config(['workforce.company_code' => 'LATCO']);
        $file = $this->workbook([[
            'EMP-001', 'CI', '1234567', null, 'Ana', null, 'Lopez', null, null,
            null, '2020-02-01', '2020-02-01', null, 'ACTIVE',
        ]]);

        $this->actingAs($this->admin())
            ->from('/admin/employees/import')
            ->post('/admin/employees/import', ['company_id' => $companyId + 1, 'file' => $file])
            ->assertRedirect('/admin/employees/import')
            ->assertSessionHasErrors('company_id');

        $this->assertSame(0, DB::table('employees')->count());
        $this->assertSame(0, DB::table('import_batches')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_duplicate_employee_code_rejects_the_whole_file_without_partial_import(): void
    {
        Storage::fake('local');
        $companyId = $this->company();
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->admin();
        $file = $this->workbook([
            ['EMP-001', 'CI', '1234567', null, 'Ana', null, 'Lopez', null, null, null, '2020-02-01', '2020-02-01', null, 'ACTIVE'],
            ['EMP-001', 'CI', '7654321', null, 'Luis', null, 'Perez', null, null, null, '2021-02-01', '2021-02-01', null, 'ACTIVE'],
        ]);

        $this->actingAs($admin)
            ->from('/admin/employees/import')
            ->post('/admin/employees/import', ['file' => $file])
            ->assertRedirect('/admin/employees/import')
            ->assertSessionHasErrors('file');

        $this->assertSame(0, DB::table('employees')->count());
        $this->assertSame(0, DB::table('import_batches')->count());
        $this->assertSame(0, DB::table('import_rows')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_existing_employee_code_rejects_the_whole_file(): void
    {
        Storage::fake('local');
        $companyId = $this->company();
        config(['workforce.company_code' => 'LATCO']);
        $admin = $this->admin();
        DB::table('employees')->insert([
            'company_id' => $companyId,
            'employee_code' => 'EMP-001',
            'document_type' => 'CI',
            'identity_document' => '1234567',
            'first_name' => 'Ana',
            'first_surname' => 'Lopez',
            'hire_date' => '2020-02-01',
            'seniority_date' => '2020-02-01',
            'status' => 'ACTIVE',
        ]);
        $file = $this->workbook([
            ['EMP-002', 'CI', '7654321', null, 'Luis', null, 'Perez', null, null, null, '2021-02-01', '2021-02-01', null, 'ACTIVE'],
            ['EMP-001', 'CI', '1234567', null, 'Ana', null, 'Lopez', null, null, null, '2020-02-01', '2020-02-01', null, 'ACTIVE'],
        ]);

        $this->actingAs($admin)
            ->from('/admin/employees/import')
            ->post('/admin/employees/import', ['file' => $file])
            ->assertRedirect('/admin/employees/import')
            ->assertSessionHasErrors('file');

        $this->assertSame(1, DB::table('employees')->count());
        $this->assertSame(0, DB::table('import_batches')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_test_seeder_is_idempotent_and_creates_a_verified_admin(): void
    {
        $seeder = app(AdminTestSeeder::class);
        $seeder->run();
        $seeder->run();

        $admin = User::where('email', 'admin@example.test')->sole();
        $this->assertTrue($admin->is_admin);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertSame(1, User::where('email', 'admin@example.test')->count());
        $this->assertDatabaseHas('companies', [
            'code' => 'DEMO-IMPORT',
            'legal_name' => 'Demo Import Company',
            'active' => true,
        ]);
        $this->assertSame(1, DB::table('companies')->where('code', 'DEMO-IMPORT')->count());
    }

    private function company(): int
    {
        return (int) DB::table('companies')->insertGetId([
            'code' => 'LATCO',
            'legal_name' => 'Example Company',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function admin(): User
    {
        return $this->administrativeUser([
            'email' => 'admin@example.test',
            'email_verified_at' => now(),
            'is_admin' => true,
        ]);
    }

    private function workbook(array $employeeRows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'employee-import-');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues([
            'employee_code', 'document_type', 'identity_document', 'identity_complement',
            'first_name', 'middle_name', 'first_surname', 'second_surname', 'married_surname',
            'date_of_birth', 'hire_date', 'seniority_date', 'termination_date', 'status',
        ]));
        foreach ($employeeRows as $employeeRow) {
            $writer->addRow(Row::fromValues($employeeRow));
        }
        $writer->close();
        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('employees.xlsx', $contents);
    }
}
