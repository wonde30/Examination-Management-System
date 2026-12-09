<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AcademicUnit;
use App\Models\AcademicUnitType;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseOffering;
use App\Models\Program;
use App\Models\ProgramCourse;
use App\Models\Section;
use App\Models\SectionMembership;
use App\Models\Semester;
use App\Models\StudentProfile;
use App\Models\StudentProgramEnrollment;
use App\Models\User;
use App\Support\AcademicRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AcademicIntegrity
{
    public function __construct(private AccessControl $access) {}

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    private function scoped(string $resource, int $id, User $actor, string $permission): Model
    {
        return $this->access->scope($actor, $permission, $resource, AcademicRegistry::model($resource)->newQuery())->findOrFail($id);
    }

    private function active(Model $model, string $field): void
    {
        if (($model->getAttribute('is_active') !== null && ! $model->getAttribute('is_active')) || ($model instanceof CourseOffering && $model->status !== 'active')) {
            $this->invalid($field, 'The selected record is inactive or closed.');
        }
    }

    private function immutable(Model $old, array $data, array $fields): void
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $old->getAttribute($field)) {
                $this->invalid($field, 'This relationship is historical and cannot be retargeted. Create a new record instead.');
            }
        }
    }

    public function validate(string $r, array $data, ?Model $old, User $actor, string $permission): void
    {
        $v = [...($old?->getAttributes() ?? []), ...$data];
        switch ($r) {
            case 'academic-units':
                $type = AcademicUnitType::query()->findOrFail($v['academic_unit_type_id']);
                if (! in_array($type->code, ['college', 'department'], true)) {
                    $this->invalid('academic_unit_type_id', 'Only the proposal academic unit types are supported.');
                }
                if ($type->code === 'college') {
                    if (! empty($v['parent_id'])) {
                        $this->invalid('parent_id', 'A college must not have a parent department/college.');
                    }
                    if (! $old) {
                        $this->access->require($actor, $permission, true);
                    }
                } else {
                    if (empty($v['parent_id'])) {
                        $this->invalid('parent_id', 'A department requires a parent college.');
                    }
                    $parent = $this->scoped('academic-units', (int) $v['parent_id'], $actor, $permission);
                    $parent->load('academicUnitType');
                    if ($parent->academicUnitType->code !== 'college' || ($old && $parent->id === $old->getKey())) {
                        $this->invalid('parent_id', 'A department parent must be a different college.');
                    }
                    $this->active($parent, 'parent_id');
                }
                if ($old && (AcademicUnit::query()->where('parent_id', $old->getKey())->exists() || Program::query()->where('academic_unit_id', $old->getKey())->exists() || Course::query()->where('academic_unit_id', $old->getKey())->exists())) {
                    $this->immutable($old, $data, ['parent_id', 'academic_unit_type_id']);
                }
                break;
            case 'programs': case 'courses':
                $unit = $this->scoped('academic-units', (int) $v['academic_unit_id'], $actor, $permission);
                $this->active($unit, 'academic_unit_id');
                if ($old) {
                    $used = $r === 'programs'
                        ? Section::query()->where('program_id', $old->getKey())->exists() || StudentProgramEnrollment::query()->where('program_id', $old->getKey())->exists() || ProgramCourse::query()->where('program_id', $old->getKey())->exists()
                        : CourseOffering::query()->where('course_id', $old->getKey())->exists() || DB::table('question_categories')->where('course_id', $old->getKey())->exists() || ProgramCourse::query()->where('course_id', $old->getKey())->exists();
                    if ($used) {
                        $this->immutable($old, $data, ['academic_unit_id']);
                    }
                }
                break;
            case 'academic-years':
                $this->access->require($actor, $permission, true);
                if ($v['ends_on'] < $v['starts_on']) {
                    $this->invalid('ends_on', 'End date must not precede start date.');
                }
                if ($old && Semester::query()->where('academic_year_id', $old->getKey())->where(fn ($q) => $q->where('starts_on', '<', $v['starts_on'])->orWhere('ends_on', '>', $v['ends_on']))->exists()) {
                    $this->invalid('starts_on', 'The year must contain all of its semesters.');
                }
                break;
            case 'semesters':
                $this->access->require($actor, $permission, true);
                $year = AcademicYear::query()->findOrFail($v['academic_year_id']);
                if ($v['ends_on'] < $v['starts_on'] || $v['starts_on'] < $year->starts_on->format('Y-m-d') || $v['ends_on'] > $year->ends_on->format('Y-m-d')) {
                    $this->invalid('ends_on', 'Semester dates must be ordered and inside their academic year.');
                }
                if ($old && (CourseOffering::query()->where('semester_id', $old->getKey())->exists() || SectionMembership::query()->where('semester_id', $old->getKey())->exists())) {
                    $this->immutable($old, $data, ['academic_year_id']);
                }
                break;
            case 'program-courses':
                $program = $this->scoped('programs', (int) $v['program_id'], $actor, $permission);
                $this->active($program, 'program_id');
                $course = Course::query()->findOrFail($v['course_id']);
                $this->active($course, 'course_id');
                if ($old) {
                    $this->immutable($old, $data, ['program_id', 'course_id']);
                }
                break;
            case 'sections':
                $program = $this->scoped('programs', (int) $v['program_id'], $actor, $permission);
                $this->active($program, 'program_id');
                if ($old && (CourseOffering::query()->where('section_id', $old->getKey())->exists() || SectionMembership::query()->where('section_id', $old->getKey())->exists())) {
                    $this->immutable($old, $data, ['program_id', 'cohort_year']);
                }
                break;
            case 'students': case 'instructors':
                if (! $old) {
                    $this->access->require($actor, $permission, true);
                } else {
                    $this->immutable($old, $data, ['user_id']);
                }
                $account = User::query()->findOrFail($v['user_id']);
                $this->active($account, 'user_id');
                break;
            case 'student-program-enrollments':
                $program = $this->scoped('programs', (int) $v['program_id'], $actor, $permission);
                $this->active($program, 'program_id');
                $student = StudentProfile::query()->with('user')->findOrFail($v['student_id']);
                $this->active($student->user, 'student_id');
                // A new admission has no existing unit association; only global managers may establish it.
                if (! $old) {
                    $this->access->require($actor, $permission, true);
                } else {
                    $this->immutable($old, $data, ['student_id', 'program_id', 'entry_year']);
                }
                break;
            case 'section-memberships':
                $admission = $this->scoped('student-program-enrollments', (int) $v['student_program_enrollment_id'], $actor, $permission);
                $section = $this->scoped('sections', (int) $v['section_id'], $actor, $permission);
                $this->active($section, 'section_id');
                if ($admission->status !== 'active' || $admission->program_id !== $section->program_id) {
                    $this->invalid('section_id', 'An active admission in the same program is required.');
                }
                Semester::query()->findOrFail($v['semester_id']);
                if ($old) {
                    $this->immutable($old, $data, ['student_program_enrollment_id', 'semester_id']);
                    if (CourseEnrollment::query()->where('student_id', $admission->student_id)->whereHas('courseOffering', fn ($q) => $q->where('semester_id', $old->semester_id)->whereHas('section', fn ($s) => $s->where('program_id', $admission->program_id)))->exists()) {
                        $this->immutable($old, $data, ['section_id']);
                    }
                }
                break;
            case 'course-offerings':
                $section = $this->scoped('sections', (int) $v['section_id'], $actor, $permission);
                $this->active($section, 'section_id');
                $section->load('program');
                $this->active($section->program, 'section_id');
                $course = Course::query()->findOrFail($v['course_id']);
                $this->active($course, 'course_id');
                Semester::query()->findOrFail($v['semester_id']);
                if (! ProgramCourse::query()->where('program_id', $section->program_id)->where('course_id', $course->id)->exists()) {
                    $this->invalid('course_id', 'The course must belong to the section program curriculum.');
                }
                if ($old && (CourseEnrollment::query()->where('course_offering_id', $old->getKey())->exists() || DB::table('instructor_assignments')->where('course_offering_id', $old->getKey())->exists() || DB::table('examinations')->where('course_offering_id', $old->getKey())->exists())) {
                    $this->immutable($old, $data, ['course_id', 'section_id', 'semester_id']);
                }
                break;
            case 'course-enrollments':
                $offering = $this->scoped('course-offerings', (int) $v['course_offering_id'], $actor, $permission);
                if (! $old || ($v['status'] ?? 'active') === 'active') {
                    $this->active($offering, 'course_offering_id');
                }
                $offering->load('section');
                $student = StudentProfile::query()->with('user')->findOrFail($v['student_id']);
                if (! $old || ($v['status'] ?? 'active') === 'active') {
                    $this->active($student->user, 'student_id');
                    $admission = StudentProgramEnrollment::query()->where('student_id', $student->user_id)->where('program_id', $offering->section->program_id)->where('status', 'active')->first();
                    if (! $admission || ! SectionMembership::query()->where('student_program_enrollment_id', $admission->id)->where('section_id', $offering->section_id)->where('semester_id', $offering->semester_id)->exists()) {
                        $this->invalid('student_id', 'Matching active program admission and semester section membership are required.');
                    }
                }
                if ($old) {
                    $this->immutable($old, $data, ['course_offering_id', 'student_id']);
                }
                break;
            case 'instructor-assignments':
                $offering = $this->scoped('course-offerings', (int) $v['course_offering_id'], $actor, $permission);
                $this->active($offering, 'course_offering_id');
                $instructor = $this->scoped('instructors', (int) $v['instructor_id'], $actor, $permission);
                $instructor->load('user');
                $this->active($instructor->user, 'instructor_id');
                if ($old) {
                    $this->immutable($old, $data, ['course_offering_id', 'instructor_id']);
                }
                break;
        }
    }

    public function deleting(string $r, Model $old): void
    {
        if ($r === 'program-courses' && CourseOffering::query()->where('course_id', $old->course_id)->whereHas('section', fn ($q) => $q->where('program_id', $old->program_id))->exists()) {
            abort(409);
        }
        if ($r === 'section-memberships') {
            $old->load('studentProgramEnrollment');
            if (CourseEnrollment::query()->where('student_id', $old->studentProgramEnrollment->student_id)->whereHas('courseOffering', fn ($q) => $q->where('section_id', $old->section_id)->where('semester_id', $old->semester_id))->exists()) {
                abort(409);
            }
        }
    }
}
