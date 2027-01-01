<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AcademicUnit;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class AccessAction
{
    public function __construct(private ControlPlane $control, private AuditService $audit, private AccessInvariant $invariant) {}

    public function permissions(User $actor, Role $role, array $ids): void
    {
        $this->control->run($actor, 'access.manage', function (User $fresh) use ($role, $ids): void {
            $target = Role::query()->lockForUpdate()->findOrFail($role->id);
            $codes = DB::table('permissions')->whereIn('id', $ids)->pluck('code')->all();
            if ($target->code === 'system_administrator' && array_diff(['users.view', 'users.manage', 'access.view', 'access.manage'], $codes) !== []) {
                throw ValidationException::withMessages(['permission_ids' => ['The administrator role must retain its core account/access management capabilities.']]);
            }
            $before = $target->permissions()->pluck('permissions.id')->all();
            $target->permissions()->sync($ids);
            $this->invariant->assertManagerRemains();
            $this->audit->record('access.role_permissions_updated', $target, $fresh, ['permission_ids' => $before], ['permission_ids' => $ids]);
        }, true);
    }

    public function assignment(User $actor, User $target, array $data): RoleAssignment
    {
        return $this->control->run($actor, 'access.manage', function (User $fresh) use ($target, $data): RoleAssignment {
            $role = Role::query()->findOrFail($data['role_id']);
            $mode = $data['scope_mode'];
            $units = array_map('intval', $data['unit_ids'] ?? []);
            if (! in_array($mode, config('batch2_access.allowed_modes.'.$role->code, []), true)) {
                throw ValidationException::withMessages(['scope_mode' => ['This scope mode is not valid for the proposal actor.']]);
            }
            if (($mode === 'unit' && $units === []) || ($mode !== 'unit' && $units !== [])) {
                throw ValidationException::withMessages(['unit_ids' => ['Unit scope needs one or more units; other modes must have no unit list.']]);
            }
            if (in_array($role->code, ['department_head', 'academic_dean'], true)) {
                $expected = $role->code === 'department_head' ? 'department' : 'college';
                if (AcademicUnit::query()->whereIn('id', $units)->whereDoesntHave('academicUnitType', fn ($q) => $q->where('code', $expected))->exists()) {
                    throw ValidationException::withMessages(['unit_ids' => ['Choose units matching the actor responsibility: '.$expected.'.']]);
                }
            }
            $user = User::query()->lockForUpdate()->findOrFail($target->id);
            $record = RoleAssignment::query()->where('user_id', $user->id)->where('role_id', $role->id)->first();
            $before = $record ? ['scope_mode' => $record->scope_mode, 'unit_ids' => $record->userUnitScopes()->pluck('academic_unit_id')->all(), 'expires_at' => $record->expires_at] : [];
            $expiry = isset($data['expires_at']) && $data['expires_at'] !== null ? CarbonImmutable::parse($data['expires_at'], 'UTC') : null;
            if ($expiry !== null && $expiry <= CarbonImmutable::now('UTC')) {
                throw ValidationException::withMessages(['expires_at' => ['A time-bound acting assignment must expire in the future.']]);
            }
            $record ??= new RoleAssignment;
            $record->user_id = $user->id;
            $record->role_id = $role->id;
            $record->scope_mode = $mode;
            $record->expires_at = $expiry?->format('Y-m-d H:i:s.u');
            $record->save();
            $record->userUnitScopes()->delete();
            foreach ($units as $id) {
                DB::table('user_unit_scopes')->insert(['role_user_id' => $record->id, 'academic_unit_id' => $id]);
            }
            $this->invariant->assertManagerRemains();
            $this->audit->record('access.role_assignment_saved', $user, $fresh, $before, ['role_id' => $role->id, 'scope_mode' => $mode, 'unit_ids' => $units, 'expires_at' => $expiry?->toISOString()]);

            return $record;
        }, true);
    }

    public function remove(User $actor, User $target, RoleAssignment $assignment): void
    {
        $this->control->run($actor, 'access.manage', function (User $fresh) use ($target, $assignment): void {
            $record = RoleAssignment::query()->lockForUpdate()->where('user_id', $target->id)->findOrFail($assignment->id);
            $before = ['role_id' => $record->role_id, 'scope_mode' => $record->scope_mode, 'unit_ids' => $record->userUnitScopes()->pluck('academic_unit_id')->all()];
            $record->userUnitScopes()->delete();
            $record->delete();
            $this->invariant->assertManagerRemains();
            $this->audit->record('access.role_assignment_removed', $target, $fresh, $before);
        }, true);
    }
}
