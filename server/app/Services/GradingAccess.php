<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;

final class GradingAccess
{
    public function __construct(private AccessControl $access, private ExaminationAccess $examAccess) {}

    public function attempt(User $u, string $permission, int $id, bool $lock = false): object
    {
        $this->access->require($u, $permission);
        $q = DB::table('examination_attempts')->where('id', $id);
        if ($lock) {
            $q->lockForUpdate();
        }$a = $q->firstOrFail();
        $v = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->firstOrFail();
        // Authorization read, not the global administrative/identity write lock.
        $this->examAccess->query($u, $permission, 'examinations')->where('id', $v->examination_id)->firstOrFail();

        return $a;
    }

    public function closed(object $a): void
    {
        if (! in_array($a->status, ['submitted', 'auto_submitted'], true) || $a->submitted_at === null) {
            abort(409, 'Only submitted or auto-submitted attempts can be graded or published.');
        }
    }

    public function run(User $u, string $permission, int $id, Closure $work): mixed
    {
        $this->access->require($u, $permission);

        return DB::transaction(function () use ($u, $permission, $id, $work) {
            $fresh = User::query()->where('id', $u->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->is_active || $fresh->auth_version !== $u->auth_version) {
                throw new AuthenticationException;
            }
            $this->access->clearRequestCache();
            $a = $this->attempt($fresh, $permission, $id, true);
            $this->closed($a);

            return $work($fresh, $a);
        }, 3);
    }

    public function versionAttempt(User $u, string $permission, int $id): object
    {
        $this->access->require($u, $permission);
        $v = DB::table('result_versions')->where('id', $id)->firstOrFail();
        $r = DB::table('results')->where('id', $v->result_id)->firstOrFail();

        return $this->attempt($u, $permission, $r->examination_attempt_id);
    }
}
