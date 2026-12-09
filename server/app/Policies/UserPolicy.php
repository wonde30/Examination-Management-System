<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Services\AccessControl;

final class UserPolicy
{
    public function __construct(private AccessControl $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->global($actor, 'users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->access->global($actor, 'users.manage');
    }

    public function update(User $actor, User $target): bool
    {
        return $this->create($actor);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $this->access->global($actor, 'users.reset_password');
    }
}
