<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Database\Seeders\ExaminationReferenceSeeder;
use Illuminate\Support\Facades\DB;

/** Synthetic records for isolated tests only. Never run as university production seed data. */
final class ExaminationFixture
{
    public static function create(): array
    {
        (new ExaminationReferenceSeeder)->run();
        $student = User::factory()->create();
        $instructor = User::factory()->create();
        $unitType = DB::table('academic_unit_types')->where('code', 'college')->value('id');
        $college = DB::table('academic_units')->insertGetId(['academic_unit_type_id' => $unitType, 'code' => 'TEST-COL', 'name' => 'Fixture College']);
        $department = DB::table('academic_units')->insertGetId(['academic_unit_type_id' => DB::table('academic_unit_types')->where('code', 'department')->value('id'), 'parent_id' => $college, 'code' => 'TEST-DEP', 'name' => 'Fixture Department']);
        $program = DB::table('programs')->insertGetId(['academic_unit_id' => $department, 'code' => 'TEST-PROG', 'name' => 'Fixture Program']);
        $year = DB::table('academic_years')->insertGetId(['code' => 'TEST-YEAR', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $semester = DB::table('semesters')->insertGetId(['academic_year_id' => $year, 'code' => 'TEST-S1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30']);
        $course = DB::table('courses')->insertGetId(['academic_unit_id' => $department, 'code' => 'TEST-COURSE', 'name' => 'Fixture Course']);
        DB::table('program_courses')->insert(['program_id' => $program, 'course_id' => $course]);
        $section = DB::table('sections')->insertGetId(['program_id' => $program, 'code' => 'TEST-A', 'cohort_year' => 2026]);
        DB::table('student_profiles')->insert(['user_id' => $student->id, 'student_number' => 'TEST-STUDENT']);
        DB::table('instructor_profiles')->insert(['user_id' => $instructor->id, 'employee_number' => 'TEST-INSTRUCTOR']);
        $admission = DB::table('student_program_enrollments')->insertGetId(['student_id' => $student->id, 'program_id' => $program, 'entry_year' => 2026]);
        DB::table('section_memberships')->insert(['student_program_enrollment_id' => $admission, 'section_id' => $section, 'semester_id' => $semester]);
        $offering = DB::table('course_offerings')->insertGetId(['course_id' => $course, 'section_id' => $section, 'semester_id' => $semester]);
        $enrollment = DB::table('course_enrollments')->insertGetId(['course_offering_id' => $offering, 'student_id' => $student->id]);
        DB::table('instructor_assignments')->insert(['course_offering_id' => $offering, 'instructor_id' => $instructor->id]);
        $category = DB::table('question_categories')->insertGetId(['course_id' => $course, 'name' => 'Fixture category']);
        $question = DB::table('questions')->insertGetId(['question_category_id' => $category, 'author_id' => $instructor->id]);
        $questionVersion = DB::table('question_versions')->insertGetId(['question_id' => $question, 'version_no' => 1, 'question_type_id' => DB::table('question_types')->where('code', 'mcq')->value('id'), 'prompt' => 'Fixture question only', 'created_at' => now()]);
        $option = DB::table('question_options')->insertGetId(['question_version_id' => $questionVersion, 'position' => 1, 'body' => 'Fixture option']);
        DB::table('question_options')->insert(['question_version_id' => $questionVersion, 'position' => 2, 'body' => 'Other fixture option']);
        DB::table('question_choice_settings')->insert(['question_version_id' => $questionVersion]);
        DB::table('question_choice_keys')->insert(['question_option_id' => $option]);
        $type = DB::table('examination_types')->insertGetId(['code' => 'TEST-EXAM-TYPE', 'name' => 'Fixture examination type']);
        $examination = DB::table('examinations')->insertGetId(['course_offering_id' => $offering, 'code' => 'TEST-EXAM', 'created_by' => $instructor->id]);
        $revision = DB::table('examination_revisions')->insertGetId(['examination_id' => $examination, 'revision_no' => 1, 'title' => 'Fixture Paper', 'instructions' => 'Test data only', 'examination_type_id' => $type, 'starts_at' => '2026-03-01 10:00:00', 'ends_at' => '2026-03-01 12:00:00', 'duration_seconds' => 3600, 'weight_percent' => '30.0000']);
        $paperQuestion = DB::table('examination_questions')->insertGetId(['examination_revision_id' => $revision, 'question_version_id' => $questionVersion, 'position' => 1, 'max_mark' => '10.0000']);
        $eligibility = DB::table('examination_eligibilities')->insertGetId(['examination_id' => $examination, 'course_enrollment_id' => $enrollment, 'status' => 'eligible', 'decided_by' => $instructor->id, 'decided_at' => now()]);
        $attempt = DB::table('examination_attempts')->insertGetId(['examination_eligibility_id' => $eligibility, 'examination_revision_id' => $revision, 'attempt_no' => 1, 'started_at' => '2026-03-01 10:00:00', 'deadline_at' => '2026-03-01 11:00:00']);
        $attemptQuestion = DB::table('attempt_questions')->insertGetId(['examination_attempt_id' => $attempt, 'examination_question_id' => $paperQuestion, 'position' => 1]);
        $response = DB::table('responses')->insertGetId(['attempt_question_id' => $attemptQuestion, 'saved_at' => now()]);
        DB::table('response_choices')->insert(['response_id' => $response, 'question_option_id' => $option]);

        return compact('student', 'instructor', 'college', 'department', 'program', 'course', 'section', 'semester', 'offering', 'enrollment', 'question', 'questionVersion', 'option', 'examination', 'revision', 'paperQuestion', 'eligibility', 'attempt', 'attemptQuestion', 'response');
    }
}
