<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AccountAction
{
    public function __construct(private ControlPlane $control, private AuditService $audit, private AccessInvariant $invariant) {}

    public function save(User $actor, array $data, ?int $id = null): User
    {
        try {
            return $this->control->run($actor, 'users.manage', function (User $fresh) use ($data, $id): User {
                $user = $id === null ? new User : User::query()->lockForUpdate()->findOrFail($id);
                $before = $user->only(['id', 'name', 'email', 'is_active']);
                if ($id === $fresh->id && array_key_exists('is_active', $data) && ! $data['is_active']) {
                    throw ValidationException::withMessages(['is_active' => ['Use another authorized administrator to deactivate your own account.']]);
                }
                foreach (['name', 'email', 'is_active'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $user->setAttribute($field, $field === 'email' ? mb_strtolower(trim($data[$field])) : $data[$field]);
                    }
                }
                if ($id === null) {
                    $user->password = Hash::make($data['password']);
                    $user->is_active = $data['is_active'] ?? true;
                }
                $revoke = $id !== null && $user->isDirty(['is_active', 'email']);
                if ($user->isDirty('email') && $id !== null) {
                    $user->email_verified_at = null;
                }
                if ($revoke) {
                    $user->auth_version++;
                }
                $user->save();
                if ($revoke) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }
                $this->invariant->assertManagerRemains();
                $this->audit->record($id === null ? 'users.created' : 'users.updated', $user, $fresh, $before, $user->only(['id', 'name', 'email', 'is_active']));

                return $user->refresh();
            }, true);
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::withMessages(['email' => ['This email is already registered.']]);
            }
            throw $e;
        }
    }

    public function resetPassword(User $actor, int $id, string $password): void
    {
        $this->control->run($actor, 'users.reset_password', function (User $fresh) use ($id, $password): void {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $user->password = Hash::make($password);
            $user->auth_version++;
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->audit->record('users.credentials_reset', $user, $fresh, metadata: ['all_sessions_revoked' => true]);
        }, true);
    }
}
