<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

final class IdentityPresenter
{
    public function present(User $user): array
    {
        $user->load(['roleAssignments.role.permissions', 'roleAssignments.userUnitScopes', 'studentProfile', 'instructorProfile']);

        $direct = app(DirectPermissions::class)->grants($user);

        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_active' => $user->is_active,
            'roles' => $user->roleAssignments->map(fn ($a) => [
                'assignment_id' => $a->id, 'id' => $a->role->id, 'code' => $a->role->code, 'name' => $a->role->name,
                'permission_codes' => $a->role->permissions->pluck('code')->sort()->values()->all(),
                'scope_mode' => $a->scope_mode, 'unit_ids' => $a->userUnitScopes->pluck('academic_unit_id')->all(),
            ])->values()->all(),
            'direct_permissions' => $direct->map(fn ($g) => ['id' => $g->id, 'permission_id' => $g->permission_id, 'code' => $g->code, 'scope_mode' => $g->scope_mode, 'unit_ids' => $g->userUnitScopes->pluck('academic_unit_id')->all()])->all(),
            'permissions' => $user->roleAssignments->flatMap(fn ($a) => $a->role->permissions->pluck('code'))->concat($direct->pluck('code'))->unique()->sort()->values()->all(),
            'student_profile' => $user->studentProfile ? ['student_number' => $user->studentProfile->student_number] : null,
            'instructor_profile' => $user->instructorProfile ? ['employee_number' => $user->instructorProfile->employee_number] : null,
        ];
    }
}
