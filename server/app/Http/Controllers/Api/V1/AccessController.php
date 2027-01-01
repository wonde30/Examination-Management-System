<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicUnitType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\AccessAction;
use App\Services\AccessControl;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AccessController extends Controller
{
    public function __construct(private AccessControl $access, private AccessAction $action) {}

    public function roles(Request $r): JsonResponse
    {
        $this->access->require($r->user(), 'access.view');

        return ApiResponse::success(Role::query()->with('permissions')->orderBy('id')->get()->map(fn ($role) => [
            'id' => $role->id, 'code' => $role->code, 'name' => $role->name,
            'permission_ids' => $role->permissions->pluck('id')->all(), 'allowed_scope_modes' => config('batch2_access.allowed_modes.'.$role->code, []),
        ])->all());
    }

    public function permissions(Request $r): JsonResponse
    {
        $this->access->require($r->user(), 'access.view');

        return ApiResponse::success(Permission::query()->orderBy('code')->get(['id', 'code', 'description'])->toArray());
    }

    public function unitTypes(Request $r): JsonResponse
    {
        $this->access->require($r->user(), 'academic_units.view');

        return ApiResponse::success(AcademicUnitType::query()->orderBy('id')->get(['id', 'code', 'name'])->toArray());
    }

    public function setPermissions(Request $r, int $id): JsonResponse
    {
        $this->access->require($r->user(), 'access.manage', true);
        $role = Role::query()->findOrFail($id);
        $this->keys($r, ['permission_ids']);
        $d = $r->validate(['permission_ids' => ['present', 'array', 'max:500'], 'permission_ids.*' => ['required', 'integer', 'distinct', 'exists:permissions,id']]);
        $this->action->permissions($r->user(), $role, array_map('intval', $d['permission_ids']));

        return ApiResponse::success(null, 'Role permissions updated.');
    }

    public function assignments(Request $r, int $id): JsonResponse
    {
        $this->access->require($r->user(), 'access.view', true);
        $user = User::query()->findOrFail($id);

        return ApiResponse::success($user->roleAssignments()->with('role', 'userUnitScopes')->get()->map(fn ($a) => [
            'id' => $a->id, 'role_id' => $a->role_id, 'role_code' => $a->role->code, 'scope_mode' => $a->scope_mode, 'unit_ids' => $a->userUnitScopes->pluck('academic_unit_id')->all(), 'expires_at' => $this->expiry($a->expires_at),
        ])->all());
    }

    public function assign(Request $r, int $id): JsonResponse
    {
        $this->access->require($r->user(), 'access.manage', true);
        $user = User::query()->findOrFail($id);
        $this->keys($r, ['role_id', 'scope_mode', 'unit_ids', 'expires_at']);
        $d = $r->validate(['role_id' => ['required', 'integer', 'exists:roles,id'], 'scope_mode' => ['required', 'in:global,unit,assigned,self'], 'unit_ids' => ['sometimes', 'array', 'max:500'], 'unit_ids.*' => ['required', 'integer', 'distinct', 'exists:academic_units,id'], 'expires_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i:s\Z', 'after:now']]);
        $record = $this->action->assignment($r->user(), $user, $d);

        return ApiResponse::success(['id' => $record->id, 'user_id' => $user->id, 'role_id' => $record->role_id, 'scope_mode' => $record->scope_mode, 'expires_at' => $this->expiry($record->expires_at)], 'Role assignment saved.');
    }

    /** Expiry DTO format matches OperationsController direct grants: ISO-8601 UTC with a Z suffix. */
    private function expiry(?string $expiresAt): ?string
    {
        return $expiresAt === null ? null : CarbonImmutable::parse($expiresAt, 'UTC')->format('Y-m-d\TH:i:s\Z');
    }

    public function remove(Request $r, int $id, int $assignment): JsonResponse
    {
        $this->access->require($r->user(), 'access.manage', true);
        $user = User::query()->findOrFail($id);
        $assignment = RoleAssignment::query()->where('user_id', $id)->findOrFail($assignment);
        $this->action->remove($r->user(), $user, $assignment);

        return ApiResponse::success(null, 'Role assignment removed.');
    }

    private function keys(Request $r, array $keys): void
    {
        if (array_diff(array_keys($r->all()), $keys) !== []) {
            throw ValidationException::withMessages(['fields' => ['Unsupported access-management field.']]);
        }
    }
}
