<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdministrativeAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_role_permissions_authorize_administration(): void
    {
        $user = User::factory()->create(['is_admin' => true, 'active' => true]);
        $this->actingAs($user)->get('/admin/access')->assertForbidden();
        $role = DB::table('roles')->where('key', 'system-admin')->value('id');
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $user->id]);
        $this->withoutVite()->get('/admin/access')->assertOk();
        $this->put("/admin/access/users/{$user->id}/roles", ['roles' => []])->assertSessionHasErrors('roles');
    }

    public function test_admin_can_assign_and_revoke_independent_permissions_and_audit_the_changes(): void
    {
        config(['workforce.company_code' => 'LATCO']);
        DB::table('companies')->insert(['code' => 'LATCO', 'legal_name' => 'LATCO']);
        $admin = $this->administrativeUser();
        $member = User::factory()->create(['active' => true]);
        $this->withoutVite()->actingAs($admin)->post('/admin/access/roles', [
            'name' => 'Payroll viewer', 'permissions' => ['payroll.view'],
        ])->assertSessionHasNoErrors();
        $role = DB::table('roles')->where('name', 'Payroll viewer')->value('id');
        $this->put("/admin/access/users/{$member->id}/roles", ['roles' => [$role]])->assertSessionHasNoErrors();

        $this->actingAs($member)->get('/admin/payroll')->assertOk();
        $this->post('/admin/payroll')->assertForbidden();
        $this->get('/admin/employees')->assertForbidden();
        $this->get('/admin/access')->assertForbidden();
        $this->actingAs($admin)->put("/admin/access/users/{$member->id}/roles", ['roles' => []])->assertSessionHasNoErrors();
        $this->actingAs($member)->get('/admin/payroll')->assertForbidden();

        $event = DB::table('audit_logs')->where('entity_type', 'user_access')->where('entity_id', $member->id)->latest('id')->first();
        $this->assertSame($admin->id, $event->actor_user_id);
        $this->assertSame(['roles' => [$role]], json_decode($event->old_values_json, true));
        $this->assertSame(['roles' => []], json_decode($event->new_values_json, true));
    }

    public function test_bootstrap_can_create_the_first_user_without_a_default_password(): void
    {
        $this->artisan('access:bootstrap', ['email' => 'first@example.test', '--create' => true])
            ->expectsQuestion('Nombre de la cuenta', 'First Administrator')
            ->expectsQuestion('Contraseña (al menos 12 caracteres)', 'custom-test-password')
            ->expectsQuestion('Repita la contraseña', 'custom-test-password')
            ->assertSuccessful();

        $user = User::where('email', 'first@example.test')->sole();
        $this->assertTrue(Hash::check('custom-test-password', $user->password));
        $this->assertDatabaseHas('role_user', ['user_id' => $user->id]);
        $other = User::factory()->create(['active' => true]);
        $this->artisan('access:bootstrap', ['email' => $other->email])->assertFailed();
        $this->assertDatabaseMissing('role_user', ['user_id' => $other->id]);
    }

    public function test_last_admin_cannot_unverify_their_email(): void
    {
        $admin = $this->administrativeUser();
        $originalEmail = $admin->email;
        $this->actingAs($admin)->patch('/settings/profile', [
            'name' => $admin->name,
            'email' => 'replacement@example.test',
        ])->assertSessionHasErrors('email');

        $this->assertSame($originalEmail, $admin->fresh()->email);
        $this->assertNotNull($admin->fresh()->email_verified_at);
    }

    public function test_upgrade_assigns_the_protected_role_to_existing_legacy_admins_only(): void
    {
        $migration = require database_path('migrations/2026_11_22_000002_create_administrative_roles.php');
        $migration->down();
        $legacy = User::factory()->create(['is_admin' => true, 'active' => true]);
        $other = User::factory()->create(['is_admin' => false, 'active' => true]);
        $migration->up();

        $this->actingAs($legacy)->withoutVite()->get('/admin/access')->assertOk();
        $this->actingAs($other)->get('/admin/access')->assertForbidden();
    }
}
