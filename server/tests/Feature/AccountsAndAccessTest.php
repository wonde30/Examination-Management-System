<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BatchTwoPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;

class AccountsAndAccessTest extends BatchTwoTestCase
{
    public function test_admin_can_create_update_and_deactivate_an_account(): void
    {
        $this->browser($this->admin());
        $response = $this->postJson('/api/v1/users', ['name' => 'Fixture User', 'email' => 'created@example.test', 'password' => 'Fixture-Password!27', 'password_confirmation' => 'Fixture-Password!27'])->assertCreated()->assertJsonMissingPath('data.password');
        $id = $response->json('data.id');
        $this->patchJson('/api/v1/users/'.$id, ['name' => 'Updated Fixture'])->assertOk()->assertJsonPath('data.name', 'Updated Fixture');
        $this->patchJson('/api/v1/users/'.$id, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame(2, User::query()->findOrFail($id)->auth_version);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.created', 'subject_key' => (string) $id]);
    }

    public function test_account_payload_cannot_mass_assign_roles_or_verification(): void
    {
        $this->browser($this->admin());
        $this->postJson('/api/v1/users', ['name' => 'Attack', 'email' => 'attack@example.test', 'password' => 'Fixture-Password!27', 'password_confirmation' => 'Fixture-Password!27', 'roles' => [1], 'email_verified_at' => now()->toISOString()])->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => 'attack@example.test']);
    }

    public function test_student_cannot_list_or_mutate_accounts_and_existence_is_not_leaked(): void
    {
        $f = AcademicFixture::create();
        $this->role($f['student'], 'student', 'self');
        $this->browser($f['student']);
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/users/'.$f['instructor']->id)->assertForbidden();
        $this->getJson('/api/v1/users/999999')->assertForbidden();
        $this->patchJson('/api/v1/users/'.$f['student']->id, ['is_active' => false])->assertForbidden();
    }

    public function test_password_reset_uses_hashing_revokes_all_sessions_and_does_not_audit_the_secret(): void
    {
        $actor = $this->admin();
        $target = User::factory()->create();
        $this->browser($actor);
        DB::table('sessions')->insert(['id' => 'fixture-old-session', 'user_id' => $target->id, 'payload' => 'fixture', 'last_activity' => time()]);
        $this->putJson('/api/v1/users/'.$target->id.'/password', ['password' => 'Replacement-Password!27', 'password_confirmation' => 'Replacement-Password!27'])->assertOk();
        $target->refresh();
        $this->assertTrue(Hash::check('Replacement-Password!27', $target->password));
        $this->assertSame(2, $target->auth_version);
        $this->assertDatabaseMissing('sessions', ['id' => 'fixture-old-session']);
        $this->assertStringNotContainsString('Replacement-Password!27', json_encode(DB::table('audit_logs')->get()->toArray()));
    }

    public function test_self_deactivation_and_removal_of_last_manager_are_blocked_atomically(): void
    {
        $admin = $this->admin();
        $this->browser($admin);
        $this->patchJson('/api/v1/users/'.$admin->id, ['is_active' => false])->assertUnprocessable();
        $assignment = DB::table('role_user')->where('user_id', $admin->id)->value('id');
        $this->deleteJson('/api/v1/users/'.$admin->id.'/role-assignments/'.$assignment)->assertStatus(409);
        $this->assertDatabaseHas('role_user', ['id' => $assignment]);
    }

    public function test_core_admin_grants_cannot_be_removed(): void
    {
        $this->browser($this->admin());
        $role = Role::query()->where('code', 'system_administrator')->firstOrFail();
        $before = $role->permissions()->count();
        $this->putJson('/api/v1/roles/'.$role->id.'/permissions', ['permission_ids' => []])->assertUnprocessable();
        $this->assertSame($before, $role->permissions()->count());
    }

    public function test_scopes_are_validated_against_the_eight_actor_responsibilities(): void
    {
        $a = AcademicFixture::create();
        $this->browser($this->admin());
        $student = Role::query()->where('code', 'student')->value('id');
        $this->postJson('/api/v1/users/'.$a['student']->id.'/role-assignments', ['role_id' => $student, 'scope_mode' => 'global'])->assertUnprocessable();
        $head = Role::query()->where('code', 'department_head')->value('id');
        $this->postJson('/api/v1/users/'.$a['instructor']->id.'/role-assignments', ['role_id' => $head, 'scope_mode' => 'unit', 'unit_ids' => [$a['college']]])->assertUnprocessable();
        $this->postJson('/api/v1/users/'.$a['instructor']->id.'/role-assignments', ['role_id' => $head, 'scope_mode' => 'unit', 'unit_ids' => [$a['department']]])->assertOk();
        $this->assertDatabaseHas('user_unit_scopes', ['academic_unit_id' => $a['department']]);
    }

    public function test_reseeding_never_restores_revoked_role_permissions(): void
    {
        $role = Role::query()->where('code', 'department_head')->firstOrFail();
        $permission = DB::table('permissions')->where('code', 'courses.view')->value('id');
        $role->permissions()->detach($permission);
        $this->seed(BatchTwoPermissionsSeeder::class);
        $this->assertFalse($role->permissions()->where('permissions.id', $permission)->exists());
    }

    public function test_revocation_is_effective_on_the_next_request_without_relogin(): void
    {
        $f = AcademicFixture::create();
        $head = User::factory()->create();
        $this->role($head, 'department_head', 'unit', [$f['department']]);
        $this->browser($head);
        $this->getJson('/api/v1/courses')->assertOk()->assertJsonCount(1, 'data');
        $role = Role::query()->where('code', 'department_head')->firstOrFail();
        $role->permissions()->detach(DB::table('permissions')->where('code', 'courses.view')->value('id'));
        $this->getJson('/api/v1/courses')->assertForbidden();
    }

    public function test_account_edit_permission_alone_cannot_reset_an_administrator_password(): void
    {
        $admin = $this->admin();
        $operator = User::factory()->create();
        $this->capability('ict_support_officer', 'users.manage');
        $this->role($operator, 'ict_support_officer', 'global');
        $this->browser($operator);
        $this->putJson('/api/v1/users/'.$admin->id.'/password', ['password' => 'Unauthorized-Password!27', 'password_confirmation' => 'Unauthorized-Password!27'])->assertForbidden();
    }
}
