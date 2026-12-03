<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_foreign_employee_direct_routes_preserve_stored_data(): void
    {
        config(['workforce.company_code' => 'LATCO']);
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'Operating company']);
        $foreign = DB::table('companies')->insertGetId(['code' => 'OTHER', 'legal_name' => 'Other company']);
        $id = DB::table('employees')->insertGetId([
            'company_id' => $foreign, 'employee_code' => 'FOREIGN', 'document_type' => 'CI',
            'first_name' => 'Other', 'first_surname' => 'Employee', 'status' => 'ACTIVE',
        ]);
        $this->actingAs($this->administrativeUser());
        $before = DB::table('employees')->orderBy('id')->get()->toJson();

        $this->get("/admin/employees/{$id}")->assertNotFound();
        $this->get("/admin/employees/{$id}/edit")->assertNotFound();
        $this->put("/admin/employees/{$id}", ['full_name' => 'Changed Name', 'status' => 'ACTIVE'])->assertNotFound();
        $this->delete("/admin/employees/{$id}")->assertNotFound();
        $this->post("/admin/employees/{$id}/vacations", ['balance' => '5', 'reason' => 'Correction'])->assertNotFound();

        $this->assertSame($before, DB::table('employees')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('employee_profiles', 0);
        $this->assertDatabaseCount('vacation_ledger', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_employee_create_uses_operating_company_and_rejects_company_override(): void
    {
        $user = $this->administrativeUser();
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Operating company']);
        $otherCompany = DB::table('companies')->insertGetId(['code' => 'OTHER', 'legal_name' => 'Other company']);
        config(['workforce.company_code' => 'LATCO']);

        $this->actingAs($user)->post('/admin/employees', [
            'company_id' => $otherCompany,
            'employee_code' => 'LATCO-1',
            'full_name' => 'REYES TORRES ANA',
            'status' => 'ACTIVE',
        ])->assertSessionHasErrors('company_id');

        $this->assertDatabaseMissing('employees', ['employee_code' => 'LATCO-1']);

        $this->post('/admin/employees', [
            'employee_code' => 'LATCO-1',
            'full_name' => 'REYES TORRES ANA',
            'hire_date' => '2025-10-01',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'employee_code' => 'LATCO-1', 'company_id' => $company, 'status' => 'ACTIVE',
            'hire_date' => '2025-10-01', 'seniority_date' => '2025-10-01',
        ]);
    }

    public function test_employee_mutations_keep_audited_history_and_reserve_the_code(): void
    {
        $user = User::factory()->create(['active' => true]);
        DB::table('role_user')->insert([
            'role_id' => DB::table('roles')->where('key', 'system-admin')->value('id'),
            'user_id' => $user->id,
        ]);
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $this->actingAs($user)->post('/admin/employees', [
            'employee_code' => '007', 'full_name' => 'REYES TORRES ANA',
            'status' => 'ACTIVE', 'identity_document' => '1111111',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $id = DB::table('employees')->where('employee_code', '007')->value('id');
        $this->get("/admin/employees/{$id}")->assertOk();
        $this->assertDatabaseCount('audit_logs', 1);
        $this->put("/admin/employees/{$id}", [
            'employee_code' => '008', 'full_name' => 'REYES TORRES ANA',
        ])->assertSessionHasErrors('employee_code');
        $this->put("/admin/employees/{$id}", [
            'full_name' => 'REYES TORRES ANA MARIA', 'hire_date' => '2026-01-15', 'seniority_date' => '2025-01-15', 'status' => 'ACTIVE',
        ])->assertSessionHasNoErrors();
        $this->post("/admin/employees/{$id}/vacations", ['balance' => '-2.50', 'reason' => 'Verified correction'])
            ->assertSessionHasNoErrors();
        $this->delete("/admin/employees/{$id}")->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $id, 'employee_code' => '007', 'hire_date' => '2026-01-15', 'seniority_date' => '2026-01-15',
        ]);
        $this->assertNotNull(DB::table('employees')->find($id)->archived_at);
        $this->assertDatabaseHas('vacation_ledger', ['employee_id' => $id, 'delta_days' => '-2.50', 'actor_user_id' => $user->id]);
        $this->assertDatabaseCount('audit_logs', 4);
        $audit = DB::table('audit_logs')->where('entity_id', $id)->where('action', 'updated')->sole();
        $this->assertSame($user->id, $audit->actor_user_id);
        $this->assertSame('REYES TORRES ANA', json_decode($audit->old_values_json, true)['full_name']);
        $this->assertSame('REYES TORRES ANA MARIA', json_decode($audit->new_values_json, true)['full_name']);
    }

    public function test_permission_checks_apply_to_direct_requests_and_history_payloads(): void
    {
        $admin = $this->administrativeUser();
        $viewer = User::factory()->create(['active' => true]);
        $role = DB::table('roles')->insertGetId(['key' => 'viewer', 'name' => 'Viewer']);
        foreach (['employees.view', 'employees.update', 'employees.audit'] as $permission) {
            DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => $permission]);
        }
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $viewer->id]);
        $company = DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        $this->actingAs($admin)->post('/admin/employees', [
            'employee_code' => '007', 'full_name' => 'REYES TORRES ANA',
            'status' => 'ACTIVE', 'identity_document' => 'CONFIDENTIAL',
        ])->assertSessionHasNoErrors();
        $id = DB::table('employees')->where('employee_code', '007')->value('id');
        $this->actingAs($viewer)->get("/admin/employees/{$id}")
            ->assertOk()->assertDontSee('CONFIDENTIAL');
        $this->put("/admin/employees/{$id}", ['full_name' => 'REYES TORRES ANA', 'status' => 'ACTIVE', 'identity_document' => 'NO'])
            ->assertForbidden();
        $this->post("/admin/employees/{$id}/vacations", ['balance' => '0', 'reason' => 'No access'])->assertForbidden();
        $this->delete("/admin/employees/{$id}")->assertForbidden();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_employee_mutation_rolls_back_when_audit_insertion_fails(): void
    {
        $actor = $this->administrativeUser();
        DB::table('companies')->insertGetId(['code' => 'LATCO', 'legal_name' => 'Test company']);
        config(['workforce.company_code' => 'LATCO']);
        DB::statement("ALTER TABLE audit_logs ADD CONSTRAINT test_fail_employee_audit CHECK (entity_type != 'employee')");

        $this->actingAs($actor)->post('/admin/employees', [
            'employee_code' => '009', 'full_name' => 'REYES TORRES ANA',
            'status' => 'ACTIVE',
        ])->assertServerError();
        $this->assertDatabaseMissing('employees', ['employee_code' => '009']);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
