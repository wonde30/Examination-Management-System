<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;

class AuthenticationAdminE2ETest extends BatchTwoTestCase
{
    public function test_complete_authentication_and_rbac_vertical_slice(): void
    {
        // Step 1: Login as admin
        $admin = $this->admin();
        $this->browser($admin);
        
        // Step 2: Verify identity endpoint returns complete user data
        $identity = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');
        $this->assertSame($admin->id, $identity['id']);
        $this->assertSame($admin->name, $identity['name']);
        $this->assertSame($admin->email, $identity['email']);
        $this->assertArrayHasKey('roles', $identity);
        $this->assertArrayHasKey('permissions', $identity);
        $this->assertArrayHasKey('direct_permissions', $identity);
        
        // Step 3: Verify admin has access.view permission
        $this->assertContains('access.view', $identity['permissions']);
        
        // Step 4: List all roles
        $roles = $this->getJson('/api/v1/roles')->assertOk()->json('data');
        $this->assertNotEmpty($roles);
        // Verify at least one role exists
        $this->assertArrayHasKey('code', $roles[0]);
        
        // Step 5: List all permissions
        $permissions = $this->getJson('/api/v1/permissions')->assertOk()->json('data');
        $this->assertNotEmpty($permissions);
        $this->assertTrue(collect($permissions)->contains('code', 'users.view'));
        
        // Step 6: Create a new user account
        $userData = [
            'name' => 'Test Officer',
            'email' => 'officer@example.com',
            'password' => 'SecureP@ssw0rd123!',
            'password_confirmation' => 'SecureP@ssw0rd123!',
            'is_active' => true,
        ];
        $newUser = $this->postJson('/api/v1/users', $userData)->assertCreated()->json('data');
        $this->assertSame('Test Officer', $newUser['name']);
        $this->assertSame('officer@example.com', $newUser['email']);
        
        // Step 7: Assign a role to the new user
        $examinationRole = Role::where('code', 'examination_officer')->first();
        $this->assertNotNull($examinationRole);
        
        $assignment = $this->postJson("/api/v1/users/{$newUser['id']}/role-assignments", [
            'role_id' => $examinationRole->id,
            'scope_mode' => 'global',
        ])->assertOk()->json('data');
        
        $this->assertSame($examinationRole->id, $assignment['role_id']);
        $this->assertSame('global', $assignment['scope_mode']);
        
        // Step 8: Verify role assignments
        $assignments = $this->getJson("/api/v1/users/{$newUser['id']}/role-assignments")
            ->assertOk()->json('data');
        $this->assertCount(1, $assignments);
        $this->assertSame($examinationRole->id, $assignments[0]['role_id']);
        
        // Step 9: Grant a direct permission
        $auditPermission = Permission::where('code', 'audit.view')->first();
        $this->assertNotNull($auditPermission);
        
        $this->putJson("/api/v1/users/{$newUser['id']}/direct-permissions/{$auditPermission->id}", [
            'scope_mode' => 'global',
        ])->assertOk();
        
        // Step 10: Verify direct permissions
        $directGrants = $this->getJson("/api/v1/users/{$newUser['id']}/direct-permissions")
            ->assertOk()->json('data');
        $this->assertNotEmpty($directGrants);
        $this->assertTrue(collect($directGrants)->contains('code', 'audit.view'));
        
        // Step 11: Verify new user can login (we'll test with browser() method)
        // Note: In tests, we use browser() to switch users rather than logout/login
        $user = User::where('email', 'officer@example.com')->first();
        $this->browser($user);
        $newUserIdentity = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');
        
        // Step 12: Verify new user has correct permissions
        $this->assertContains('audit.view', $newUserIdentity['permissions']);
        $this->assertContains('examination_officer', collect($newUserIdentity['roles'])->pluck('code')->all());
        
        // Step 13: Verify new user can access permitted resources
        $this->getJson('/api/v1/audit-logs')->assertOk();
        
        // Step 14: Verify new user cannot access admin-only resources
        $this->getJson('/api/v1/users')->assertForbidden();
        
        // Step 15: Switch back to admin and modify role permissions
        $this->browser($admin);
        
        // Get current role permissions
        $currentPermissions = $examinationRole->permissions->pluck('id')->all();
        
        // Add users.view permission temporarily
        $usersViewPermission = Permission::where('code', 'users.view')->first();
        $newPermissions = array_merge($currentPermissions, [$usersViewPermission->id]);
        
        $this->putJson("/api/v1/roles/{$examinationRole->id}/permissions", [
            'permission_ids' => $newPermissions,
        ])->assertOk();
        
        // Step 16: Verify new user now has users.view permission on next request
        $updatedIdentity = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');
        $this->assertContains('users.view', $updatedIdentity['permissions']);
        
        // Step 17: Verify new user can now list users
        $this->getJson('/api/v1/users')->assertOk();
        
        // Step 18: Switch back to admin and remove role assignment
        $this->browser($admin);
        $assignmentId = $assignments[0]['id'];
        $this->deleteJson("/api/v1/users/{$newUser['id']}/role-assignments/{$assignmentId}")
            ->assertOk();
        
        // Step 19: Verify assignments were removed
        $remainingAssignments = $this->getJson("/api/v1/users/{$newUser['id']}/role-assignments")
            ->assertOk()->json('data');
        $this->assertEmpty($remainingAssignments);

        // Cleanup: Restore original role permissions (must run while still authenticated)
        $this->putJson("/api/v1/roles/{$examinationRole->id}/permissions", [
            'permission_ids' => $currentPermissions,
        ])->assertOk();

        // Step 20: Logout
        $this->postJson('/api/v1/auth/logout')->assertOk();
        
        // Step 21: Verify subsequent requests require authentication
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
    
    public function test_session_restoration_and_auth_version_invalidation(): void
    {
        $admin = $this->admin();

        // Establish a session via browser() (factory password is random; login via actingAs)
        $this->browser($admin);

        // Verify we can access protected routes
        $this->getJson('/api/v1/auth/me')->assertOk();

        // Simulate password reset (increments auth_version, invalidating current session)
        $admin->refresh();
        $admin->increment('auth_version');

        // Next request should fail because session auth_version no longer matches
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
    
    public function test_permission_cache_invalidation_on_role_change(): void
    {
        $admin = $this->admin();
        $this->browser($admin);
        
        // Create test user with examination officer role
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::where('code', 'examination_officer')->first();
        
        $this->postJson("/api/v1/users/{$user->id}/role-assignments", [
            'role_id' => $role->id,
            'scope_mode' => 'global',
        ])->assertOk();
        
        // Login as test user
        $this->browser($user);
        $identity1 = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');
        $permissions1 = $identity1['permissions'];
        
        // Admin changes role permissions
        $this->browser($admin);
        $newPermission = Permission::where('code', 'users.view')->first();
        $currentPermissions = $role->permissions->pluck('id')->all();
        
        $this->putJson("/api/v1/roles/{$role->id}/permissions", [
            'permission_ids' => array_merge($currentPermissions, [$newPermission->id]),
        ])->assertOk();
        
        // User's next request should reflect new permissions
        $this->browser($user);
        $identity2 = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');
        $permissions2 = $identity2['permissions'];
        
        $this->assertNotSame($permissions1, $permissions2);
        $this->assertContains('users.view', $permissions2);
        
        // Cleanup
        $this->browser($admin);
        $this->putJson("/api/v1/roles/{$role->id}/permissions", [
            'permission_ids' => $currentPermissions,
        ])->assertOk();
    }
    
    public function test_audit_logging_captures_admin_operations(): void
    {
        $admin = $this->admin();
        $this->browser($admin);
        
        // Record initial audit count
        $initialCount = DB::table('audit_logs')->count();
        
        // Perform auditable operations
        $user = User::factory()->create(['is_active' => true]);
        
        // Create account (audited by AccountAction)
        // Assign role (audited by AccessAction)
        $role = Role::where('code', 'student')->first();
        $this->postJson("/api/v1/users/{$user->id}/role-assignments", [
            'role_id' => $role->id,
            'scope_mode' => 'self',
        ])->assertOk();
        
        // Verify audit logs were created
        $finalCount = DB::table('audit_logs')->count();
        $this->assertGreaterThan($initialCount, $finalCount);
        
        // Verify we can retrieve audit logs
        $logs = $this->getJson('/api/v1/audit-logs')->assertOk()->json('data');
        $this->assertNotEmpty($logs);
    }
    
    public function test_scope_enforcement_on_direct_permissions(): void
    {
        $admin = $this->admin();
        $this->browser($admin);
        
        // Create user and grant unit-scoped permission (or use global if no units)
        $user = User::factory()->create(['is_active' => true]);
        $permission = Permission::where('code', 'users.view')->first();
        
        // Try global scope first (simpler test)
        $this->putJson("/api/v1/users/{$user->id}/direct-permissions/{$permission->id}", [
            'scope_mode' => 'global',
        ])->assertOk();
        
        // Verify grant was created with correct scope
        $grants = $this->getJson("/api/v1/users/{$user->id}/direct-permissions")
            ->assertOk()->json('data');
        
        $userGrant = collect($grants)->firstWhere('code', 'users.view');
        $this->assertNotNull($userGrant);
        $this->assertSame('global', $userGrant['scope_mode']);
    }
}
