<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;

/** Serialize low-volume identity/academic configuration writes, not examination attempts/autosaves. */
final class ControlPlane
{
    public function __construct(private AccessControl $access) {}

    public function run(User $actor, string $permission, Closure $work, bool $global = false): mixed
    {
        return DB::transaction(function () use ($actor, $permission, $work, $global) {
            Role::query()->where('code', 'system_administrator')->lockForUpdate()->firstOrFail();
            $fresh = User::query()->lockForUpdate()->findOrFail($actor->id);
            if (! $fresh->is_active || $fresh->auth_version !== (int) ($actor->auth_version ?? 1)) {
                throw new AuthenticationException;
            }
            $this->access->clearRequestCache();
            $this->access->require($fresh, $permission, $global);

            return $work($fresh);
        }, 3);
    }
}
