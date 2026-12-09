<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Services\AccessControl;
use App\Support\AcademicRegistry;
use Illuminate\Database\Eloquent\Model;

abstract class AcademicPolicy
{
    protected string $resource;

    public function __construct(private AccessControl $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->has($user, AcademicRegistry::get($this->resource)['permission'].'.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->scope($user, AcademicRegistry::get($this->resource)['permission'].'.view', $this->resource, $record->newQuery())->whereKey($record->getKey())->exists();
    }

    public function create(User $user): bool
    {
        $permission = AcademicRegistry::get($this->resource)['permission'].'.manage';

        return in_array($this->resource, ['academic-years', 'semesters', 'students', 'instructors', 'student-program-enrollments'], true)
            ? $this->access->global($user, $permission) : $this->access->has($user, $permission);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->scope($user, AcademicRegistry::get($this->resource)['permission'].'.manage', $this->resource, $record->newQuery())->whereKey($record->getKey())->exists();
    }

    public function delete(User $user, Model $record): bool
    {
        return AcademicRegistry::get($this->resource)['delete'] && $this->update($user, $record);
    }
}
