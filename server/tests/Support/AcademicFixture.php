<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Synthetic isolated records only; never a production academic seeder. */
final class AcademicFixture
{
    public static function create(string $tag = 'A'): array
    {
        $college = DB::table('academic_units')->insertGetId(['academic_unit_type_id' => DB::table('academic_unit_types')->where('code', 'college')->value('id'), 'code' => $tag.'-COL', 'name' => 'Fixture college '.$tag]);
        $department = DB::table('academic_units')->insertGetId(['academic_unit_type_id' => DB::table('academic_unit_types')->where('code', 'department')->value('id'), 'parent_id' => $college, 'code' => $tag.'-DEP', 'name' => 'Fixture department '.$tag]);
        $program = DB::table('programs')->insertGetId(['academic_unit_id' => $department, 'code' => $tag.'-PROG', 'name' => 'Fixture program '.$tag]);
        $course = DB::table('courses')->insertGetId(['academic_unit_id' => $department, 'code' => $tag.'-COURSE', 'name' => 'Fixture course '.$tag]);
        $mapping = DB::table('program_courses')->insertGetId(['program_id' => $program, 'course_id' => $course]);
        $year = DB::table('academic_years')->insertGetId(['code' => $tag.'-YEAR', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $semester = DB::table('semesters')->insertGetId(['academic_year_id' => $year, 'code' => 'S1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30']);
        $section = DB::table('sections')->insertGetId(['program_id' => $program, 'code' => $tag.'-SEC', 'cohort_year' => 2026]);
        $offering = DB::table('course_offerings')->insertGetId(['course_id' => $course, 'section_id' => $section, 'semester_id' => $semester]);
        $student = User::factory()->create();
        $instructor = User::factory()->create();
        DB::table('student_profiles')->insert(['user_id' => $student->id, 'student_number' => $tag.'-STUDENT']);
        DB::table('instructor_profiles')->insert(['user_id' => $instructor->id, 'employee_number' => $tag.'-INSTRUCTOR']);
        $admission = DB::table('student_program_enrollments')->insertGetId(['student_id' => $student->id, 'program_id' => $program, 'entry_year' => 2026]);
        $membership = DB::table('section_memberships')->insertGetId(['student_program_enrollment_id' => $admission, 'section_id' => $section, 'semester_id' => $semester]);
        $enrollment = DB::table('course_enrollments')->insertGetId(['course_offering_id' => $offering, 'student_id' => $student->id]);
        $assignment = DB::table('instructor_assignments')->insertGetId(['course_offering_id' => $offering, 'instructor_id' => $instructor->id]);

        return compact('college', 'department', 'program', 'course', 'mapping', 'year', 'semester', 'section', 'offering', 'student', 'instructor', 'admission', 'membership', 'enrollment', 'assignment');
    }
}
