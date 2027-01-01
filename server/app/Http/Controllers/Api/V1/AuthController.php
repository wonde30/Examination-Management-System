<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetNotification;
use App\Services\AuditService;
use App\Services\IdentityPresenter;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class AuthController extends Controller
{
    public function login(Request $request, AuditService $audit, IdentityPresenter $presenter): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:254'], 'password' => ['required', 'string', 'max:1024']]);
        $email = mb_strtolower(trim($data['email']));
        $user = User::query()->where('email', $email)->first();
        // Same bcrypt path for unknown identities; this fixed dummy hash is not an account credential.
        $hash = $user?->password ?? '$2y$12$RqYfKed7ThqGX2ea2VFt9OJZGstxLtlLzJszifyq5uZ0wS05/Llay';
        $valid = Hash::check($data['password'], $hash);
        if (! $user || ! $valid || ! $user->is_active) {
            return ApiResponse::failure('The provided credentials are invalid.', 401, 'INVALID_CREDENTIALS');
        }
        $user = DB::transaction(function () use ($user, $audit) {
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $fresh->is_active || $fresh->auth_version !== $user->auth_version || $fresh->password !== $user->password) {
                return null;
            }
            // A student may not hold concurrent active examination sessions on two devices.
            // Purge prior database sessions and bump auth_version so any surviving session is
            // rejected by EnsureActiveSession; the fresh session below stores the new version.
            $singleSession = false;
            if (DB::table('student_profiles')->where('user_id', $fresh->id)->exists()) {
                DB::table('sessions')->where('user_id', $fresh->id)->delete();
                $fresh->auth_version = (int) $fresh->auth_version + 1;
                $fresh->save();
                $singleSession = true;
            }
            $audit->record('auth.login', $fresh, $fresh, [], [], ['single_session_enforced' => $singleSession]);

            return $fresh;
        });
        if (! $user) {
            return ApiResponse::failure('The provided credentials are invalid.', 401, 'INVALID_CREDENTIALS');
        }
        Auth::guard('web')->login($user, false);
        $request->session()->regenerate();
        $request->session()->put('auth_version', $user->auth_version);

        return ApiResponse::success($presenter->present($user), 'Signed in.');
    }

    public function me(Request $request, IdentityPresenter $presenter): JsonResponse
    {
        return ApiResponse::success($presenter->present($request->user()));
    }

    public function logout(Request $request, AuditService $audit): JsonResponse
    {
        try {
            DB::transaction(fn () => $audit->record('auth.logout', $request->user(), $request->user()));
        } finally {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success(null, 'Signed out.');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);
        $email = mb_strtolower(trim($data['email']));
        
        // Rate limit: 3 per minute per email
        $key = 'forgot-password:'.$email;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $seconds = RateLimiter::availableIn($key);
            return ApiResponse::failure("Too many requests. Please try again in {$seconds} seconds.", 429, 'RATE_LIMITED');
        }
        
        RateLimiter::hit($key, 60);
        
        // No enumeration: return success regardless of email existence
        $user = User::query()->where('email', $email)->where('is_active', true)->first();
        
        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                ['token' => Hash::make($token), 'created_at' => now('UTC')]
            );
            
            $user->notify(new PasswordResetNotification($token));
        }
        
        return ApiResponse::success(null, 'If that email address is in our system, we have sent a password reset link to it.');
    }

    public function resetPassword(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'max:1024', 'confirmed'],
        ]);
        
        $email = mb_strtolower(trim($data['email']));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();
        
        if (!$record) {
            return ApiResponse::failure('Invalid or expired password reset token.', 422, 'INVALID_TOKEN');
        }
        
        // Check token expiry (60 minutes)
        $expiresAt = \Carbon\CarbonImmutable::parse($record->created_at, 'UTC')->addMinutes(60);
        if (now('UTC') > $expiresAt) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            return ApiResponse::failure('Password reset token has expired.', 422, 'EXPIRED_TOKEN');
        }
        
        // Verify token
        if (!Hash::check($data['token'], $record->token)) {
            return ApiResponse::failure('Invalid or expired password reset token.', 422, 'INVALID_TOKEN');
        }
        
        // Update password and increment auth_version
        $user = User::query()->where('email', $email)->where('is_active', true)->first();
        
        if (!$user) {
            return ApiResponse::failure('Invalid or expired password reset token.', 422, 'INVALID_TOKEN');
        }
        
        DB::transaction(function () use ($user, $data, $audit, $email) {
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            $fresh->password = Hash::make($data['password']);
            $fresh->auth_version += 1;
            $fresh->save();
            
            $audit->record('auth.password_reset', $fresh, $fresh, [], ['method' => 'self_service']);
            
            // Delete used token
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });
        
        return ApiResponse::success(null, 'Password has been reset successfully.');
    }
}