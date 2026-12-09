<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AcademicUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class AuditScopeResolver
{
    public function units(Model $target): array
    {
        $a = $target->getAttributes();
        $id = $target->getKey();
        $programUnit = fn ($program) => DB::table('programs')->where('id', $program)->value('academic_unit_id');
        $sectionUnit = fn ($section) => DB::table('sections')->join('programs', 'programs.id', '=', 'sections.program_id')->where('sections.id', $section)->value('programs.academic_unit_id');
        $offeringUnit = fn ($offering) => DB::table('course_offerings')->join('sections', 'sections.id', '=', 'course_offerings.section_id')->join('programs', 'programs.id', '=', 'sections.program_id')->where('course_offerings.id', $offering)->value('programs.academic_unit_id');
        $ids = match ($target->getTable()) {
            'question_categories' => [DB::table('courses')->where('id', $a['course_id'])->value('academic_unit_id')],
            'questions' => [DB::table('question_categories')->join('courses', 'courses.id', '=', 'question_categories.course_id')->where('question_categories.id', $a['question_category_id'])->value('courses.academic_unit_id')],
            'result_versions' => [$offeringUnit(DB::table('results')->join('result_versions', 'result_versions.result_id', '=', 'results.id')->join('examination_attempts', 'examination_attempts.id', '=', 'results.examination_attempt_id')->join('examination_revisions', 'examination_revisions.id', '=', 'examination_attempts.examination_revision_id')->join('examinations', 'examinations.id', '=', 'examination_revisions.examination_id')->where('result_versions.id', $id)->value('examinations.course_offering_id'))],
            'examination_attempts' => [$offeringUnit(DB::table('examination_revisions')->join('examinations', 'examinations.id', '=', 'examination_revisions.examination_id')->where('examination_revisions.id', $a['examination_revision_id'])->value('examinations.course_offering_id'))],
            'examinations' => [$offeringUnit($a['course_offering_id'])],
            'examination_revisions', 'examination_eligibilities' => [$offeringUnit(DB::table('examinations')->where('id', $a['examination_id'])->value('course_offering_id'))],
            'academic_units' => [$id],
            'programs' => [$a['academic_unit_id']],
            'courses' => [$a['academic_unit_id'], ...DB::table('program_courses')->join('programs', 'programs.id', '=', 'program_courses.program_id')->where('course_id', $id)->pluck('programs.academic_unit_id')->all()],
            'sections', 'program_courses', 'student_program_enrollments' => [$programUnit($a['program_id'])],
            'section_memberships', 'course_offerings' => [$sectionUnit($a['section_id'])],
            'course_enrollments', 'instructor_assignments' => [$offeringUnit($a['course_offering_id'])],
            'student_profiles' => DB::table('student_program_enrollments')->join('programs', 'programs.id', '=', 'student_program_enrollments.program_id')->where('student_id', $id)->pluck('programs.academic_unit_id')->all(),
            'instructor_profiles' => [
                ...DB::table('instructor_assignments')->join('course_offerings', 'course_offerings.id', '=', 'instructor_assignments.course_offering_id')->join('sections', 'sections.id', '=', 'course_offerings.section_id')->join('programs', 'programs.id', '=', 'sections.program_id')->where('instructor_id', $id)->pluck('programs.academic_unit_id')->all(),
                ...DB::table('user_unit_scopes')->join('role_user', 'role_user.id', '=', 'user_unit_scopes.role_user_id')->where('role_user.user_id', $id)->pluck('academic_unit_id')->all(),
            ],
            default => [], // Global identity/access events have no invented academic ownership.
        };
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        $parents = AcademicUnit::query()->pluck('parent_id', 'id')->all();
        do {
            $old = count($ids);
            foreach ($ids as $unit) {
                $parent = $parents[$unit] ?? null;
                if ($parent !== null && ! in_array((int) $parent, $ids, true)) {
                    $ids[] = (int) $parent;
                }
            }
        } while ($old !== count($ids));

        return $ids;
    }
}
