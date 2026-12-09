<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class StudentExaminationAccess
{
    public function __construct(private AccessControl $access) {}

    public function require(User $u, string $permission): void
    {
        // Student routes always act on self. A global grant cannot impersonate another student.
        abort_unless($u->is_active && $this->access->assignments($u, $permission)->contains('scope_mode', 'self'), 403);
        abort_unless(DB::table('student_profiles')->where('user_id', $u->id)->exists(), 403);
    }

    public function fresh(User $u, string $permission): User
    {
        $fresh = User::query()->where('id', $u->id)->lockForUpdate()->firstOrFail();
        if (! $fresh->is_active || $fresh->auth_version !== $u->auth_version) {
            throw new AuthenticationException;
        }
        $this->access->clearRequestCache();
        $this->require($fresh, $permission);

        return $fresh;
    }

    public function owned(User $u, int $id, bool $lock = false): object
    {
        $q = DB::table('examination_attempts')->where('id', $id)->whereIn('examination_eligibility_id', DB::table('examination_eligibilities')->whereIn('course_enrollment_id', DB::table('course_enrollments')->where('student_id', $u->id)->select('id'))->select('id'));
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->firstOrFail();
    }

    public function attempts(User $u): Builder
    {
        return DB::table('examination_attempts')->whereIn('examination_eligibility_id', DB::table('examination_eligibilities')->whereIn('course_enrollment_id', DB::table('course_enrollments')->where('student_id', $u->id)->select('id'))->select('id'));
    }

    public function context(User $u, object $eligibility, object $exam, object $revision, bool $lock = true): void
    {
        $read = function (string $table, int $id) use ($lock) {
            $q = DB::table($table)->where('id', $id);
            if ($lock) {
                $q->sharedLock();
            }

            return $q->firstOrFail();
        };
        $enrollment = $read('course_enrollments', $eligibility->course_enrollment_id);
        abort_unless($enrollment->student_id === $u->id && $enrollment->course_offering_id === $exam->course_offering_id, 404);
        abort_unless($eligibility->status === 'eligible' && $enrollment->status === 'active', 403);
        abort_unless(in_array($revision->status, ['scheduled', 'published'], true), 403);
        $offering = $read('course_offerings', $exam->course_offering_id);
        $section = $read('sections', $offering->section_id);
        $program = $read('programs', $section->program_id);
        $course = $read('courses', $offering->course_id);
        abort_unless($offering->status === 'active' && $section->is_active && $program->is_active && $course->is_active, 403);
        $semester = $read('semesters', $offering->semester_id);
        abort_unless(CarbonImmutable::parse($revision->starts_at, 'UTC')->toDateString() >= $semester->starts_on && CarbonImmutable::parse($revision->ends_at, 'UTC')->toDateString() <= $semester->ends_on, 403);
        $member = DB::table('section_memberships')->join('student_program_enrollments', 'student_program_enrollments.id', '=', 'section_memberships.student_program_enrollment_id')->where('student_id', $u->id)->where('program_id', $program->id)->where('student_program_enrollments.status', 'active')->where('section_id', $section->id)->where('semester_id', $offering->semester_id);
        if ($lock) {
            $member->sharedLock();
        }abort_unless($member->select('section_memberships.id')->first(), 403);
    }
}
