<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BatchTwoTestCase;

final class PasswordResetTest extends BatchTwoTestCase
{
    private function createUser(string $email = 'test@wu.edu.et'): User
    {
        return User::factory()->create([
            'email' => $email,
            'password' => Hash::make('original-password-123'),
            'is_active' => true,
        ]);
    }

    public function test_forgot_password_accepts_valid_email_and_queues_notification(): void
    {
        Notification::fake();
        $user = $this->createUser();
        $this->withSession(['test' => true]);
        
        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);
        
        $response->assertOk();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        Notification::assertSentTo($user, \App\Notifications\PasswordResetNotification::class);
    }

    public function test_forgot_password_does_not_reveal_unknown_email(): void
    {
        Notification::fake();
        $this->withSession(['test' => true]);
        
        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@wu.edu.et']);
        
        $response->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'unknown@wu.edu.et']);
        Notification::assertNothingSent();
    }

    public function test_forgot_password_does_not_send_to_inactive_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'inactive@wu.edu.et', 'is_active' => false]);
        $this->withSession(['test' => true]);
        
        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);
        
        $response->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        Notification::assertNothingSent();
    }

    public function test_forgot_password_rate_limits_at_3_per_minute(): void
    {
        $user = $this->createUser();
        $this->withSession(['test' => true]);
        
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(429);
    }

    public function test_reset_password_with_valid_token_changes_password_and_increments_auth_version(): void
    {
        $user = $this->createUser();
        $token = \Illuminate\Support\Str::random(64);
        $originalAuthVersion = $user->auth_version;
        $this->withSession(['test' => true]);
        
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now('UTC'),
        ]);
        
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secure-password-456',
            'password_confirmation' => 'new-secure-password-456',
        ]);
        
        $response->assertOk();
        $user->refresh();
        $this->assertTrue(Hash::check('new-secure-password-456', $user->password));
        $this->assertEquals($originalAuthVersion + 1, $user->auth_version);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_password_rejects_expired_token(): void
    {
        $user = $this->createUser();
        $token = \Illuminate\Support\Str::random(64);
        $this->withSession(['test' => true]);
        
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now('UTC')->subMinutes(61),
        ]);
        
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-789',
            'password_confirmation' => 'new-password-789',
        ]);
        
        $response->assertStatus(422)->assertJsonPath('code', 'EXPIRED_TOKEN');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_password_rejects_invalid_token(): void
    {
        $user = $this->createUser();
        $validToken = \Illuminate\Support\Str::random(64);
        $this->withSession(['test' => true]);
        
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($validToken),
            'created_at' => now('UTC'),
        ]);
        
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'wrong-token',
            'email' => $user->email,
            'password' => 'new-password-abc',
            'password_confirmation' => 'new-password-abc',
        ]);
        
        $response->assertStatus(422)->assertJsonPath('code', 'INVALID_TOKEN');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_password_validates_password_requirements(): void
    {
        $user = $this->createUser();
        $token = \Illuminate\Support\Str::random(64);
        $this->withSession(['test' => true]);
        
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now('UTC'),
        ]);
        
        // Too short
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);
        $response->assertStatus(422);
        
        // Mismatch
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'valid-password-123',
            'password_confirmation' => 'different-password-456',
        ]);
        $response->assertStatus(422);
    }

    public function test_reset_password_deletes_token_after_successful_use(): void
    {
        $user = $this->createUser();
        $token = \Illuminate\Support\Str::random(64);
        $this->withSession(['test' => true]);
        
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now('UTC'),
        ]);
        
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-def',
            'password_confirmation' => 'new-password-def',
        ])->assertOk();
        
        // Try to use same token again
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'another-password-ghi',
            'password_confirmation' => 'another-password-ghi',
        ]);
        
        $response->assertStatus(422)->assertJsonPath('code', 'INVALID_TOKEN');
    }

    public function test_reset_password_audits_password_change(): void
    {
        $user = $this->createUser();
        $token = \Illuminate\Support\Str::random(64);
        $this->withSession(['test' => true]);
        
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now('UTC'),
        ]);
        
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'audited-password-jkl',
            'password_confirmation' => 'audited-password-jkl',
        ])->assertOk();
        
        $this->assertDatabaseHas('audit_logs', [
            'subject_table' => 'users',
            'subject_key' => (string) $user->id,
            'action' => 'auth.password_reset',
        ]);
    }
}