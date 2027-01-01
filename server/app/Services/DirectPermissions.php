<?php

namespace App\Services;

use App\Models\User;
use App\Support\AuthoringInput as Input;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DirectPermissions
{
    public function grants(User $u, ?string $permission = null): Collection
    {
        $q = DB::table('user_permission_grants as g')->join('permissions as p', 'p.id', '=', 'g.permission_id')->where('g.user_id', $u->id)
            ->where(fn ($row) => $row->whereNull('g.expires_at')->orWhere('g.expires_at', '>', now('UTC')));
        if ($permission !== null) {
            $q->where('p.code', $permission);
        }

        return $q->select(['g.id', 'g.permission_id', 'g.scope_mode', 'g.expires_at', 'p.code'])->get()->map(function ($g) {
            $g->userUnitScopes = DB::table('permission_grant_units')->where('user_permission_grant_id', $g->id)->get(['academic_unit_id']);

            return $g;
        });
    }

    public function save(User $actor, int $user, int $permission, array $d, bool $remove = false): array
    {
        app(AccessControl::class)->require($actor, 'access.manage', true);
        $d = Input::data($d, $remove ? ['expires_at' => 'sometimes|nullable|date_format:Y-m-d\TH:i:s\Z|after:now'] : ['scope_mode' => 'required|in:global,unit,assigned,self', 'unit_ids' => 'sometimes|array|max:100', 'unit_ids.*' => 'required|integer|distinct|exists:academic_units,id', 'expires_at' => 'sometimes|nullable|date_format:Y-m-d\TH:i:s\Z|after:now']);

        return app(ControlPlane::class)->run($actor, 'access.manage', function ($fresh) use ($user, $permission, $d, $remove) {
            $target = User::query()->findOrFail($user);
            $p = DB::table('permissions')->where('id', $permission)->firstOrFail();
            $old = DB::table('user_permission_grants')->where('user_id', $user)->where('permission_id', $permission)->first();
            if ($remove) {
                if ($old) {
                    DB::table('permission_grant_units')->where('user_permission_grant_id', $old->id)->delete();
                    DB::table('user_permission_grants')->where('id', $old->id)->delete();
                }
            } else {
                $mode = $d['scope_mode'];
                $units = $d['unit_ids'] ?? [];
                $self = str_starts_with($p->code, 'delivery.') || str_starts_with($p->code, 'student_results.');
                if (($self && ($mode !== 'self' || ! DB::table('student_profiles')->where('user_id', $user)->exists())) || (! $self && $mode === 'self' && ! in_array($p->code, ['notifications.view', 'dashboard.view'], true))) {
                    Input::fail('scope_mode', 'Self grants require a student profile and student delivery/result capability.');
                }
                if ($mode === 'assigned' && ! DB::table('instructor_profiles')->where('user_id', $user)->exists()) {
                    Input::fail('scope_mode', 'Assigned grants require an instructor profile.');
                }
                if (($mode === 'unit' && $units === []) || ($mode !== 'unit' && $units !== [])) {
                    Input::fail('unit_ids', 'Only unit grants require unit IDs.');
                }
                if (in_array($p->code, ['access.manage', 'users.manage', 'users.reset_password', 'backups.manage', 'backups.view', 'exam_configuration.manage'], true) && $mode !== 'global') {
                    Input::fail('scope_mode', 'This administrative capability requires global scope.');
                }
                if ($old) {
                    $id = $old->id;
                    DB::table('user_permission_grants')->where('id', $id)->update(['scope_mode' => $mode, 'granted_by' => $fresh->id, 'expires_at' => $this->expiry($d['expires_at'] ?? null)]);
                    DB::table('permission_grant_units')->where('user_permission_grant_id', $id)->delete();
                } else {
                    $id = DB::table('user_permission_grants')->insertGetId(['user_id' => $user, 'permission_id' => $permission, 'scope_mode' => $mode, 'granted_by' => $fresh->id, 'expires_at' => $this->expiry($d['expires_at'] ?? null)]);
                }
                foreach ($units as $unit) {
                    DB::table('permission_grant_units')->insert(['user_permission_grant_id' => $id, 'academic_unit_id' => $unit]);
                }
            }
            app(AccessControl::class)->clearRequestCache();
            app(AuditService::class)->record($remove ? 'access.direct_grant_removed' : 'access.direct_grant_saved', $target, $fresh, [], ['permission_id' => $permission, 'scope_mode' => $d['scope_mode'] ?? null, 'expires_at' => isset($d['expires_at']) && $d['expires_at'] !== null ? CarbonImmutable::parse($d['expires_at'], 'UTC')->toISOString() : null]);

            return ['user_id' => $user, 'permission_id' => $permission, 'removed' => $remove];
        }, true);
    }

    private function expiry(?string $expiresAt): ?string
    {
        return $expiresAt === null ? null : CarbonImmutable::parse($expiresAt, 'UTC')->format('Y-m-d H:i:s.u');
    }
}
