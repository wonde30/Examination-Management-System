<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AcademicUnit;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseOffering;
use App\Models\InstructorAssignment;
use App\Models\InstructorProfile;
use App\Models\Program;
use App\Models\ProgramCourse;
use App\Models\Section;
use App\Models\SectionMembership;
use App\Models\Semester;
use App\Models\StudentProfile;
use App\Models\StudentProgramEnrollment;
use Illuminate\Database\Eloquent\Model;

final class AcademicRegistry
{
    public const RESOURCES = [
        'academic-units' => [
            'model' => AcademicUnit::class,
            'permission' => 'academic_units',
            'table' => 'academic_units',
            'key' => 'id',
            'fields' => ['academic_unit_type_id', 'parent_id', 'code', 'name', 'is_active'],
            'search' => ['code', 'name'],
            'sort' => ['id', 'code', 'name'],
            'filters' => ['academic_unit_type_id', 'parent_id', 'is_active'],
            'delete' => false,
        ],
        'programs' => [
            'model' => Program::class,
            'permission' => 'programs',
            'table' => 'programs',
            'key' => 'id',
            'fields' => ['academic_unit_id', 'code', 'name', 'is_active'],
            'search' => ['code', 'name'],
            'sort' => ['id', 'code', 'name'],
            'filters' => ['academic_unit_id', 'is_active'],
            'delete' => false,
        ],
        'academic-years' => [
            'model' => AcademicYear::class,
            'permission' => 'academic_periods',
            'table' => 'academic_years',
            'key' => 'id',
            'fields' => ['code', 'starts_on', 'ends_on'],
            'search' => ['code'],
            'sort' => ['id', 'code'],
            'filters' => [],
            'delete' => true,
        ],
        'semesters' => [
            'model' => Semester::class,
            'permission' => 'academic_periods',
            'table' => 'semesters',
            'key' => 'id',
            'fields' => ['academic_year_id', 'code', 'starts_on', 'ends_on'],
            'search' => ['code'],
            'sort' => ['id', 'code'],
            'filters' => ['academic_year_id'],
            'delete' => true,
        ],
        'courses' => [
            'model' => Course::class,
            'permission' => 'courses',
            'table' => 'courses',
            'key' => 'id',
            'fields' => ['academic_unit_id', 'code', 'name', 'is_active'],
            'search' => ['code', 'name'],
            'sort' => ['id', 'code', 'name'],
            'filters' => ['academic_unit_id', 'is_active'],
            'delete' => false,
        ],
        'program-courses' => [
            'model' => ProgramCourse::class,
            'permission' => 'program_courses',
            'table' => 'program_courses',
            'key' => 'id',
            'fields' => ['program_id', 'course_id'],
            'search' => [],
            'sort' => ['id'],
            'filters' => ['program_id', 'course_id'],
            'delete' => true,
        ],
        'sections' => [
            'model' => Section::class,
            'permission' => 'sections',
            'table' => 'sections',
            'key' => 'id',
            'fields' => ['program_id', 'code', 'cohort_year', 'is_active'],
            'search' => ['code'],
            'sort' => ['id', 'code', 'cohort_year'],
            'filters' => ['program_id', 'cohort_year', 'is_active'],
            'delete' => false,
        ],
        'students' => [
            'model' => StudentProfile::class,
            'permission' => 'students',
            'table' => 'student_profiles',
            'key' => 'user_id',
            'fields' => ['user_id', 'student_number'],
            'search' => ['student_number'],
            'sort' => ['user_id', 'student_number'],
            'filters' => ['user_id'],
            'delete' => false,
        ],
        'instructors' => [
            'model' => InstructorProfile::class,
            'permission' => 'instructors',
            'table' => 'instructor_profiles',
            'key' => 'user_id',
            'fields' => ['user_id', 'employee_number'],
            'search' => ['employee_number'],
            'sort' => ['user_id', 'employee_number'],
            'filters' => ['user_id'],
            'delete' => false,
        ],
        'student-program-enrollments' => [
            'model' => StudentProgramEnrollment::class,
            'permission' => 'program_enrollments',
            'table' => 'student_program_enrollments',
            'key' => 'id',
            'fields' => ['student_id', 'program_id', 'entry_year', 'status'],
            'search' => [],
            'sort' => ['id', 'entry_year'],
            'filters' => ['student_id', 'program_id', 'entry_year', 'status'],
            'delete' => false,
        ],
        'section-memberships' => [
            'model' => SectionMembership::class,
            'permission' => 'section_memberships',
            'table' => 'section_memberships',
            'key' => 'id',
            'fields' => ['student_program_enrollment_id', 'section_id', 'semester_id'],
            'search' => [],
            'sort' => ['id'],
            'filters' => ['student_program_enrollment_id', 'section_id', 'semester_id'],
            'delete' => true,
        ],
        'course-offerings' => [
            'model' => CourseOffering::class,
            'permission' => 'course_offerings',
            'table' => 'course_offerings',
            'key' => 'id',
            'fields' => ['course_id', 'section_id', 'semester_id', 'status'],
            'search' => [],
            'sort' => ['id'],
            'filters' => ['course_id', 'section_id', 'semester_id', 'status'],
            'delete' => false,
        ],
        'course-enrollments' => [
            'model' => CourseEnrollment::class,
            'permission' => 'course_enrollments',
            'table' => 'course_enrollments',
            'key' => 'id',
            'fields' => ['course_offering_id', 'student_id', 'status'],
            'search' => [],
            'sort' => ['id', 'created_at'],
            'filters' => ['course_offering_id', 'student_id', 'status'],
            'delete' => false,
        ],
        'instructor-assignments' => [
            'model' => InstructorAssignment::class,
            'permission' => 'instructor_assignments',
            'table' => 'instructor_assignments',
            'key' => 'id',
            'fields' => ['course_offering_id', 'instructor_id'],
            'search' => [],
            'sort' => ['id', 'created_at'],
            'filters' => ['course_offering_id', 'instructor_id'],
            'delete' => true,
        ],
    ];

    public static function get(string $resource): array
    {
        return self::RESOURCES[$resource] ?? throw new \InvalidArgumentException('Unknown configured academic resource.');
    }

    public static function model(string $resource): Model
    {
        $class = self::get($resource)['model'];

        return new $class;
    }

    public static function rules(string $resource, bool $update): array
    {
        $required = $update ? 'sometimes' : 'required';

        return match ($resource) {
            'academic-units' => [
                'academic_unit_type_id' => [$required, 'integer', 'min:1', 'exists:academic_unit_types,id'],
                'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:academic_units,id'],
                'code' => [$required, 'string', 'max:40'],
                'name' => [$required, 'string', 'max:120'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'programs' => [
                'academic_unit_id' => [$required, 'integer', 'min:1', 'exists:academic_units,id'],
                'code' => [$required, 'string', 'max:40'],
                'name' => [$required, 'string', 'max:120'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'academic-years' => [
                'code' => [$required, 'string', 'max:30'],
                'starts_on' => [$required, 'date_format:Y-m-d'],
                'ends_on' => [$required, 'date_format:Y-m-d'],
            ],
            'semesters' => [
                'academic_year_id' => [$required, 'integer', 'min:1', 'exists:academic_years,id'],
                'code' => [$required, 'string', 'max:30'],
                'starts_on' => [$required, 'date_format:Y-m-d'],
                'ends_on' => [$required, 'date_format:Y-m-d'],
            ],
            'courses' => [
                'academic_unit_id' => [$required, 'integer', 'min:1', 'exists:academic_units,id'],
                'code' => [$required, 'string', 'max:40'],
                'name' => [$required, 'string', 'max:120'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'program-courses' => [
                'program_id' => [$required, 'integer', 'min:1', 'exists:programs,id'],
                'course_id' => [$required, 'integer', 'min:1', 'exists:courses,id'],
            ],
            'sections' => [
                'program_id' => [$required, 'integer', 'min:1', 'exists:programs,id'],
                'code' => [$required, 'string', 'max:40'],
                'cohort_year' => [$required, 'integer', 'min:1', 'max:9999'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'students' => [
                'user_id' => [$required, 'integer', 'min:1', 'exists:users,id'],
                'student_number' => [$required, 'string', 'max:60'],
            ],
            'instructors' => [
                'user_id' => [$required, 'integer', 'min:1', 'exists:users,id'],
                'employee_number' => [$required, 'string', 'max:60'],
            ],
            'student-program-enrollments' => [
                'student_id' => [$required, 'integer', 'min:1', 'exists:student_profiles,user_id'],
                'program_id' => [$required, 'integer', 'min:1', 'exists:programs,id'],
                'entry_year' => [$required, 'integer', 'min:1', 'max:9999'],
                'status' => ['sometimes', 'in:active,completed,withdrawn'],
            ],
            'section-memberships' => [
                'student_program_enrollment_id' => [$required, 'integer', 'min:1', 'exists:student_program_enrollments,id'],
                'section_id' => [$required, 'integer', 'min:1', 'exists:sections,id'],
                'semester_id' => [$required, 'integer', 'min:1', 'exists:semesters,id'],
            ],
            'course-offerings' => [
                'course_id' => [$required, 'integer', 'min:1', 'exists:courses,id'],
                'section_id' => [$required, 'integer', 'min:1', 'exists:sections,id'],
                'semester_id' => [$required, 'integer', 'min:1', 'exists:semesters,id'],
                'status' => ['sometimes', 'in:active,closed'],
            ],
            'course-enrollments' => [
                'course_offering_id' => [$required, 'integer', 'min:1', 'exists:course_offerings,id'],
                'student_id' => [$required, 'integer', 'min:1', 'exists:student_profiles,user_id'],
                'status' => ['sometimes', 'in:active,withdrawn,completed'],
            ],
            'instructor-assignments' => [
                'course_offering_id' => [$required, 'integer', 'min:1', 'exists:course_offerings,id'],
                'instructor_id' => [$required, 'integer', 'min:1', 'exists:instructor_profiles,user_id'],
            ],
        };
    }
}
