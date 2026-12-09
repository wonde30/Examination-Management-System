<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AnnouncementAudience
{
    public function users(int $id): Builder
    {
        $a = DB::table('announcements')->where('id', $id)->firstOrFail();
        $q = DB::table('users')->where('users.is_active', true);
        if ($a->audience_mode === 'global') {
            return $q;
        }
        $roles = DB::table('announcement_roles')->where('announcement_id', $id)->pluck('role_id')->all();
        $units = DB::table('announcement_units')->where('announcement_id', $id)->pluck('academic_unit_id')->all();
        $courses = DB::table('announcement_courses')->where('announcement_id', $id)->pluck('course_offering_id')->all();
        if (! $roles && ! $units && ! $courses) {
            return $q->whereRaw('1=0');
        }
        if ($roles) {
            $q->whereIn('users.id', DB::table('role_user')->whereIn('role_id', $roles)->select('user_id'));
        }
        if ($units) {
            $parents = DB::table('academic_units')->pluck('parent_id', 'id')->all();
            do {
                $before = count($units);
                foreach ($parents as $unit => $parent) {
                    if (in_array($parent, $units, true) && ! in_array($unit, $units, true)) {
                        $units[] = $unit;
                    }
                }
            } while (count($units) > $before);
            $q->where(function ($u) use ($units) {
                $u->whereIn('users.id', DB::table('role_user')->join('user_unit_scopes', 'user_unit_scopes.role_user_id', '=', 'role_user.id')->whereIn('academic_unit_id', $units)->select('role_user.user_id'))
                    ->orWhereIn('users.id', DB::table('student_program_enrollments')->join('programs', 'programs.id', '=', 'student_program_enrollments.program_id')->where('student_program_enrollments.status', 'active')->whereIn('programs.academic_unit_id', $units)->select('student_id'))
                    ->orWhereIn('users.id', DB::table('instructor_assignments')->join('course_offerings', 'course_offerings.id', '=', 'instructor_assignments.course_offering_id')->join('sections', 'sections.id', '=', 'course_offerings.section_id')->join('programs', 'programs.id', '=', 'sections.program_id')->whereIn('programs.academic_unit_id', $units)->select('instructor_id'));
            });
        }
        if ($courses) {
            $q->where(fn ($u) => $u->whereIn('users.id', DB::table('course_enrollments')->whereIn('course_offering_id', $courses)->where('status', 'active')->select('student_id'))->orWhereIn('users.id', DB::table('instructor_assignments')->whereIn('course_offering_id', $courses)->select('instructor_id')));
        }

        return $q;
    }

    public function visible(User $u, int $id): bool
    {
        return $this->users($id)->where('users.id', $u->id)->exists();
    }
}
