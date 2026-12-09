<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RoleAssignment;

final class AccessInvariant
{
    public function assertManagerRemains(): void
    {
        $exists = RoleAssignment::query()->where('scope_mode', 'global')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->whereHas('role.permissions', fn ($q) => $q->where('code', 'access.manage'))->exists();
        abort_unless($exists, 409);
    }
}
