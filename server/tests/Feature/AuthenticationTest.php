<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BatchTwoTestCase;

class AuthenticationTest extends BatchTwoTestCase
{
    public function test_cookie_login_returns_identity_and_session_without_tokens(): void
    {
        $user = $this->admin();
        $user->password = Hash::make('Fixture-Password!27');
        $user->save();
        $this->withSession(['before_login' => true]);
        $oldId = session()->getId();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Fixture-Password!27'])
            ->assertOk()->assertJsonPath('data.id', $user->id)->assertJsonPath('data.roles.0.code', 'system_administrator')
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.auth_version')->assertJsonMissingPath('data.token');
        $this->assertNotSame($oldId, session()->getId());
        $this->assertSame($user->auth_version, session('auth_version'));
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_id' => $user->id]);
    }

    public function test_wrong_password_unknown_identity_and_inactive_account_share_the_error(): void
    {
        $user = User::factory()->create();
        $user->password = Hash::make('Fixture-Password!27');
        $user->is_active = false;
        $user->save();
        foreach ([['email' => $user->email, 'password' => 'Fixture-Password!27'], ['email' => $user->email, 'password' => 'wrong'], ['email' => 'unknown@example.test', 'password' => 'wrong']] as $credentials) {
            $this->postJson('/api/v1/auth/login', $credentials)->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
        }
    }

    public function test_login_requires_a_stateful_frontend_context(): void
    {
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', ['email' => 'not-used@example.test', 'password' => 'wrong'])->assertStatus(419);
    }

    public function test_bearer_header_never_looks_up_a_missing_token_table(): void
    {
        $this->withHeader('Authorization', 'Bearer 1|invalid-token')->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertFalse(Schema::hasTable('personal_access_tokens'));
    }

    public function test_login_is_rate_limited_and_malformed_email_does_not_crash_the_limiter(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => ['bad'], 'password' => 'bad'])->assertUnprocessable();
        for ($n = 0; $n < 5; $n++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'rate@example.test', 'password' => 'bad'])->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'rate@example.test', 'password' => 'bad'])->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_logout_invalidates_the_session(): void
    {
        $user = $this->admin();
        $this->browser($user);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_id' => $user->id]);
    }

    public function test_revoked_epoch_cannot_resume_after_reactivation(): void
    {
        $user = $this->admin();
        $this->browser($user);
        DB::table('users')->where('id', $user->id)->update(['is_active' => true, 'auth_version' => $user->auth_version + 1]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_no_public_registration_endpoint_is_added(): void
    {
        $this->postJson('/api/v1/auth/register')->assertNotFound();
    }
}
