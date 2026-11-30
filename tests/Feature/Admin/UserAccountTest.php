<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_edit_and_delete_an_account_with_a_role(): void
    {
        $admin = $this->administrativeUser();
        $role = DB::table('roles')->insertGetId(['key' => 'account-test', 'name' => 'Consulta de personal']);
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'employees.view']);
        $replacementRole = DB::table('roles')->insertGetId(['key' => 'account-test-updated', 'name' => 'Consulta de asistencia']);
        $credentials = [
            'name' => 'Cuenta de prueba',
            'email' => 'Cuenta@Example.test',
            'password' => 'personal-test-123',
            'password_confirmation' => 'personal-test-123',
            'roles' => [$role],
        ];

        $this->actingAs($admin)->get(route('admin.accounts.create'))->assertOk()->assertSee('Consulta de personal');
        $this->post(route('admin.accounts.store'), $credentials)->assertRedirect(route('admin.accounts.index'));
        $account = User::query()->where('email', 'cuenta@example.test')->sole();
        $this->assertTrue($account->hasVerifiedEmail());
        $this->assertTrue(Hash::check($credentials['password'], $account->password));
        $this->assertDatabaseHas('role_user', ['user_id' => $account->id, 'role_id' => $role]);
        $this->get(route('admin.accounts.index'))->assertOk()->assertSee('cuenta@example.test')->assertSee('Consulta de personal');
        $this->get(route('admin.accounts.edit', $account))->assertOk()->assertSee('Editar cuenta');
        $this->post(route('admin.accounts.store'), $credentials)->assertSessionHasErrors('email');

        $this->post(route('logout'));
        $this->get(route('admin.accounts.index'))->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('admin.accounts.index'));
        $this->post(route('login.store'), ['email' => $account->email, 'password' => $credentials['password']])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($account);
        $this->get(route('dashboard'))->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee(route('admin.employees.index'))->assertDontSee(route('admin.accounts.index'));
        $this->get(route('admin.accounts.index'))->assertForbidden()
            ->assertSee('Administrador del sistema')->assertSee('Volver al inicio');
        $this->getJson(route('admin.accounts.index'))->assertForbidden()->assertJsonStructure(['message']);
        $this->delete(route('admin.accounts.destroy', $admin))->assertForbidden();

        $this->actingAs($admin)->put(route('admin.accounts.update', $account), [
            'name' => 'Cuenta editada', 'email' => 'editada@example.test', 'roles' => [$replacementRole], 'password' => '',
        ])->assertRedirect(route('admin.accounts.index'));
        $account->refresh();
        $this->assertSame('Cuenta editada', $account->name);
        $this->assertTrue(Hash::check($credentials['password'], $account->password));
        $this->assertDatabaseMissing('role_user', ['user_id' => $account->id, 'role_id' => $role]);
        $this->assertDatabaseHas('role_user', ['user_id' => $account->id, 'role_id' => $replacementRole]);

        $this->put(route('admin.accounts.update', $account), [
            'name' => $account->name, 'email' => $account->email, 'roles' => [$replacementRole],
            'password' => 'personal-new-123', 'password_confirmation' => 'personal-new-123',
        ])->assertRedirect(route('admin.accounts.index'));
        $this->assertTrue(Hash::check('personal-new-123', $account->refresh()->password));

        $auditId = DB::table('audit_logs')->insertGetId([
            'actor_user_id' => $account->id, 'entity_type' => 'user_access', 'entity_id' => $account->id,
            'action' => 'roles_changed', 'created_at' => now(),
        ]);
        $this->delete(route('admin.accounts.destroy', $account))->assertRedirect(route('admin.accounts.index'));
        $this->assertSoftDeleted($account);
        $this->assertDatabaseMissing('role_user', ['user_id' => $account->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $auditId, 'actor_user_id' => $account->id]);
        $this->get(route('admin.accounts.index'))->assertOk()->assertDontSee('Cuenta editada');
        $this->get(route('admin.accounts.edit', $account))->assertNotFound();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'editada@example.test', 'password' => 'personal-new-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($admin)->post(route('admin.accounts.store'), [...$credentials, 'email' => 'editada@example.test'])
            ->assertRedirect(route('admin.accounts.index'));
    }

    public function test_new_administrator_can_sign_in_from_the_accounts_link(): void
    {
        $this->actingAs($this->administrativeUser())->post(route('admin.accounts.store'), [
            'name' => 'Administradora de prueba',
            'email' => 'administradora@example.test',
            'password' => 'personal-test-123',
            'password_confirmation' => 'personal-test-123',
            'roles' => [DB::table('roles')->where('key', 'system-admin')->soleValue('id')],
        ])->assertRedirect(route('admin.accounts.index'));

        $this->post(route('logout'))->assertRedirect();
        $this->get(route('admin.accounts.index'))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => 'administradora@example.test', 'password' => 'personal-test-123'])
            ->assertRedirect(route('admin.accounts.index'));
        $this->get(route('admin.accounts.index'))->assertOk()->assertSee('administradora@example.test');
    }

    public function test_last_eligible_admin_cannot_be_removed_or_lose_their_role(): void
    {
        $admin = $this->administrativeUser();
        $this->actingAs($admin)->from(route('admin.accounts.index'))->delete(route('admin.accounts.destroy', $admin))
            ->assertSessionHasErrors('account');
        $this->put(route('admin.accounts.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'roles' => [],
        ])->assertSessionHasErrors('roles');
        $this->get(route('admin.accounts.index'))->assertOk();

        $this->administrativeUser();
        $this->delete(route('admin.accounts.destroy', $admin))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSoftDeleted($admin);
    }
}
