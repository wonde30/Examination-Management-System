<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AcademicUnit;
use App\Models\CourseOffering;
use App\Models\RoleAssignment;
use App\Models\StudentProgramEnrollment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AccessControl
{
    /** Permission and scope MUST come from the same assignment, never a cross-role union. */
    public function assignments(User $user, string $permission): Collection
    {
        if (! $user->is_active) {
            return collect();
        }

        $key = 'acl.grants.'.$user->id.'.'.$permission;
        if (request()->attributes->has($key)) {
            return request()->attributes->get($key);
        }
        $assignments = RoleAssignment::query()->with('userUnitScopes')
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->whereHas('role.permissions', fn (Builder $q) => $q->where('code', $permission))->get();
        $assignments = $assignments->concat(app(DirectPermissions::class)->grants($user, $permission));
        request()->attributes->set($key, $assignments);

        return $assignments;
    }

    public function clearRequestCache(): void
    {
        foreach (request()->attributes->keys() as $key) {
            if (str_starts_with($key, 'acl.grants.')) {
                request()->attributes->remove($key);
            }
        }
    }

    public function has(User $user, string $permission): bool
    {
        return $this->assignments($user, $permission)->isNotEmpty();
    }

    public function global(User $user, string $permission): bool
    {
        return $this->assignments($user, $permission)->contains('scope_mode', 'global');
    }

    public function require(User $user, string $permission, bool $global = false): void
    {
        if (! ($global ? $this->global($user, $permission) : $this->has($user, $permission))) {
            throw new AuthorizationException;
        }
    }

    public function unitIds(User $user, string $permission): array
    {
        $roots = $this->assignments($user, $permission)->where('scope_mode', 'unit')
            ->flatMap(fn ($a) => $a->userUnitScopes->pluck('academic_unit_id'))->map(fn ($id) => (int) $id)->unique()->all();
        $ids = $roots;
        $parents = AcademicUnit::query()->pluck('parent_id', 'id')->all();
        do {
            $old = count($ids);
            foreach ($parents as $id => $parent) {
                if ($parent !== null && in_array((int) $parent, $ids, true) && ! in_array((int) $id, $ids, true)) {
                    $ids[] = (int) $id;
                }
            }
        } while (count($ids) !== $old);

        return array_values($ids);
    }

    public function requireUnit(User $user, string $permission, ?int $unitId): void
    {
        $this->require($user, $permission);
        if (! $this->global($user, $permission) && ($unitId === null || ! in_array($unitId, $this->unitIds($user, $permission), true))) {
            throw new AuthorizationException;
        }
    }

    public function scope(User $user, string $permission, string $resource, Builder $query): Builder
    {
        $assignments = $this->assignments($user, $permission);
        if ($assignments->contains('scope_mode', 'global')) {
            return $query;
        }
        if ($assignments->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }
        if (in_array($resource, ['academic-years', 'semesters'], true)) {
            // Non-sensitive global reference data: reading requires a capability; writing requires global scope.
            return $query;
        }
        $units = $this->unitIds($user, $permission);

        return $query->where(function (Builder $or) use ($user, $permission, $resource, $assignments, $units): void {
            $or->whereRaw('1 = 0');
            if ($units !== []) {
                $or->orWhere(fn (Builder $q) => $this->unitClause($q, $resource, $units, str_ends_with($permission, '.view')));
            }
            foreach (['assigned', 'self'] as $mode) {
                if ($assignments->contains('scope_mode', $mode)) {
                    $or->orWhere(fn (Builder $q) => $this->personalClause($q, $resource, $user, $mode));
                }
            }
        });
    }

    private function unitClause(Builder $q, string $r, array $ids, bool $read): void
    {
        $in = fn (Builder $x) => $x->whereIn('academic_unit_id', $ids);
        $offering = fn (Builder $x) => $x->whereHas('section.program', $in);
        switch ($r) {
            case 'academic-units': $q->whereIn('id', $ids);
                break;
            case 'programs': $q->whereIn('academic_unit_id', $ids);
                break;
            case 'courses':
                $q->where(function (Builder $x) use ($ids, $read, $in): void {
                    $x->whereIn('academic_unit_id', $ids);
                    if ($read) {
                        $x->orWhereHas('programCourses.program', $in);
                    }
                });
                break;
            case 'sections': case 'program-courses': case 'student-program-enrollments':
                $q->whereHas('program', $in);
                break;
            case 'section-memberships': $q->whereHas('section.program', $in);
                break;
            case 'course-offerings': $offering($q);
                break;
            case 'course-enrollments': case 'instructor-assignments': $q->whereHas('courseOffering', $offering);
                break;
            case 'students': $q->whereHas('studentProgramEnrollments.program', $in);
                break;
            case 'instructors':
                $q->where(function (Builder $x) use ($ids, $offering): void {
                    $x->whereHas('user.roleAssignments.userUnitScopes', fn (Builder $s) => $s->whereIn('academic_unit_id', $ids))
                        ->orWhereHas('instructorAssignments.courseOffering', $offering);
                });
                break;
            default: $q->whereRaw('1 = 0');
        }
    }

    private function personalClause(Builder $q, string $r, User $user, string $mode): void
    {
        $offers = $mode === 'assigned'
            ? DB::table('instructor_assignments')->where('instructor_id', $user->id)->pluck('course_offering_id')->all()
            : DB::table('course_enrollments')->where('student_id', $user->id)->pluck('course_offering_id')->all();
        $offeringRows = CourseOffering::query()->with('section')->whereIn('id', $offers)->get();
        $sectionIds = $offeringRows->pluck('section_id')->all();
        $programIds = $offeringRows->map(fn ($o) => $o->section->program_id)->all();
        if ($mode === 'self') {
            $programIds = array_unique([...$programIds, ...StudentProgramEnrollment::query()->where('student_id', $user->id)->pluck('program_id')->all()]);
            $sectionIds = array_unique([...$sectionIds, ...DB::table('section_memberships')->join('student_program_enrollments', 'student_program_enrollments.id', '=', 'section_memberships.student_program_enrollment_id')
                ->where('student_program_enrollments.student_id', $user->id)->pluck('section_memberships.section_id')->all()]);
        }
        switch ($r) {
            case 'academic-units':
                $ids = DB::table('programs')->whereIn('id', $programIds)->pluck('academic_unit_id')->all();
                $ids = array_unique([...$ids, ...DB::table('courses')->whereIn('id', $offeringRows->pluck('course_id'))->pluck('academic_unit_id')->all()]);
                $parents = AcademicUnit::query()->pluck('parent_id', 'id')->all();
                do {
                    $old = count($ids);
                    foreach ($ids as $id) {
                        $parent = $parents[$id] ?? null;
                        if ($parent !== null && ! in_array((int) $parent, $ids, true)) {
                            $ids[] = (int) $parent;
                        }
                    }
                } while ($old !== count($ids));
                $q->whereIn('id', $ids);
                break;
            case 'programs': $q->whereIn('id', $programIds);
                break;
            case 'courses': $q->whereIn('id', $offeringRows->pluck('course_id'));
                break;
            case 'program-courses': $q->whereIn('program_id', $programIds);
                break;
            case 'sections': $q->whereIn('id', $sectionIds);
                break;
            case 'course-offerings': $q->whereIn('id', $offers);
                break;
            case 'course-enrollments':
                $mode === 'self' ? $q->where('student_id', $user->id) : $q->whereIn('course_offering_id', $offers);
                break;
            case 'instructor-assignments': $q->whereIn('course_offering_id', $offers);
                break;
            case 'instructors': $q->where('user_id', $user->id);
                break;
            case 'students':
                $mode === 'self' ? $q->where('user_id', $user->id) : $q->whereHas('courseEnrollments', fn (Builder $x) => $x->whereIn('course_offering_id', $offers));
                break;
            case 'student-program-enrollments':
                if ($mode === 'self') {
                    $q->where('student_id', $user->id);
                } else {
                    $q->whereIn('program_id', $programIds)->whereHas('student.courseEnrollments', fn (Builder $x) => $x->whereIn('course_offering_id', $offers));
                } break;
            case 'section-memberships':
                if ($mode === 'self') {
                    $q->whereHas('studentProgramEnrollment', fn (Builder $x) => $x->where('student_id', $user->id));
                } else {
                    $q->whereExists(function ($sub) use ($offers): void {
                        $sub->selectRaw('1')->from('course_offerings as scope_offerings')
                            ->join('course_enrollments as scope_enrollments', 'scope_enrollments.course_offering_id', '=', 'scope_offerings.id')
                            ->join('student_program_enrollments as scope_admissions', 'scope_admissions.student_id', '=', 'scope_enrollments.student_id')
                            ->whereColumn('scope_admissions.id', 'section_memberships.student_program_enrollment_id')
                            ->whereColumn('scope_offerings.section_id', 'section_memberships.section_id')
                            ->whereColumn('scope_offerings.semester_id', 'section_memberships.semester_id')
                            ->whereIn('scope_offerings.id', $offers);
                    });
                } break;
            default: $q->whereRaw('1 = 0');
        }
    }
}
