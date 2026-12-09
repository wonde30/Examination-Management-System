<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;

class AcademicManagementTest extends BatchTwoTestCase
{
    public function test_admin_can_provision_an_entire_valid_academic_chain_using_the_api(): void
    {
        $this->browser($this->admin());
        $college = $this->postJson('/api/v1/academic-units', ['academic_unit_type_id' => DB::table('academic_unit_types')->where('code', 'college')->value('id'), 'code' => 'API-COL', 'name' => 'Fixture College'])->assertCreated()->json('data.id');
        $dept = $this->postJson('/api/v1/academic-units', ['academic_unit_type_id' => DB::table('academic_unit_types')->where('code', 'department')->value('id'), 'parent_id' => $college, 'code' => 'API-DEP', 'name' => 'Fixture Department'])->assertCreated()->json('data.id');
        $program = $this->postJson('/api/v1/programs', ['academic_unit_id' => $dept, 'code' => 'API-PROG', 'name' => 'Fixture Program'])->assertCreated()->json('data.id');
        $course = $this->postJson('/api/v1/courses', ['academic_unit_id' => $dept, 'code' => 'API-COURSE', 'name' => 'Fixture Course'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/program-courses', ['program_id' => $program, 'course_id' => $course])->assertCreated();
        $year = $this->postJson('/api/v1/academic-years', ['code' => 'API-YEAR', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'])->assertCreated()->json('data.id');
        $semester = $this->postJson('/api/v1/semesters', ['academic_year_id' => $year, 'code' => 'S1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30'])->assertCreated()->json('data.id');
        $section = $this->postJson('/api/v1/sections', ['program_id' => $program, 'code' => 'API-A', 'cohort_year' => 2026])->assertCreated()->json('data.id');
        $offering = $this->postJson('/api/v1/course-offerings', ['course_id' => $course, 'section_id' => $section, 'semester_id' => $semester])->assertCreated()->json('data.id');
        $student = User::factory()->create();
        $teacher = User::factory()->create();
        $this->postJson('/api/v1/students', ['user_id' => $student->id, 'student_number' => 'API-STUDENT'])->assertCreated();
        $this->postJson('/api/v1/instructors', ['user_id' => $teacher->id, 'employee_number' => 'API-EMPLOYEE'])->assertCreated();
        $admission = $this->postJson('/api/v1/student-program-enrollments', ['student_id' => $student->id, 'program_id' => $program, 'entry_year' => 2026])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/section-memberships', ['student_program_enrollment_id' => $admission, 'section_id' => $section, 'semester_id' => $semester])->assertCreated();
        $this->postJson('/api/v1/course-enrollments', ['student_id' => $student->id, 'course_offering_id' => $offering])->assertCreated();
        $assignment = $this->postJson('/api/v1/instructor-assignments', ['instructor_id' => $teacher->id, 'course_offering_id' => $offering])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/instructor-assignments/'.$assignment)->assertOk()->assertJsonPath('data.instructor_name', $teacher->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'course-enrollments.created']);
    }

    public function test_all_academic_lists_and_detail_routes_work_with_explicit_payloads(): void
    {
        $f = AcademicFixture::create();
        $this->browser($this->admin());
        $ids = ['academic-units' => $f['department'], 'programs' => $f['program'], 'courses' => $f['course'], 'program-courses' => $f['mapping'], 'academic-years' => $f['year'], 'semesters' => $f['semester'], 'sections' => $f['section'], 'students' => $f['student']->id, 'instructors' => $f['instructor']->id, 'student-program-enrollments' => $f['admission'], 'section-memberships' => $f['membership'], 'course-offerings' => $f['offering'], 'course-enrollments' => $f['enrollment'], 'instructor-assignments' => $f['assignment']];
        foreach ($ids as $resource => $id) {
            $this->getJson('/api/v1/'.$resource)->assertOk()->assertJsonStructure(['data', 'meta' => ['pagination']]);
            $this->getJson('/api/v1/'.$resource.'/'.$id)->assertOk()->assertJsonPath('data.id', $id);
        }
    }

    public function test_invalid_hierarchy_semester_bounds_and_unknown_fields_are_rejected(): void
    {
        $f = AcademicFixture::create();
        $this->browser($this->admin());
        $type = DB::table('academic_unit_types')->where('code', 'department')->value('id');
        $this->postJson('/api/v1/academic-units', ['academic_unit_type_id' => $type, 'parent_id' => $f['department'], 'name' => 'Invalid', 'code' => 'INVALID'])->assertUnprocessable();
        $this->patchJson('/api/v1/semesters/'.$f['semester'], ['ends_on' => '2027-01-01'])->assertUnprocessable();
        $this->patchJson('/api/v1/academic-years/'.$f['year'], ['starts_on' => '2026-03-01'])->assertUnprocessable();
        $this->patchJson('/api/v1/courses/'.$f['course'], ['name' => 'Tampered', 'role_id' => 1])->assertUnprocessable();
        $this->assertDatabaseHas('courses', ['id' => $f['course'], 'name' => 'Fixture course A']);
    }

    public function test_used_structural_relationships_cannot_be_retargeted(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $this->browser($this->admin());
        $this->patchJson('/api/v1/course-offerings/'.$a['offering'], ['semester_id' => $b['semester']])->assertUnprocessable();
        $this->patchJson('/api/v1/programs/'.$a['program'], ['academic_unit_id' => $b['department']])->assertUnprocessable();
        $this->patchJson('/api/v1/sections/'.$a['section'], ['program_id' => $b['program']])->assertUnprocessable();
        $this->patchJson('/api/v1/course-enrollments/'.$a['enrollment'], ['student_id' => $b['student']->id])->assertUnprocessable();
        $this->assertDatabaseHas('course_offerings', ['id' => $a['offering'], 'semester_id' => $a['semester']]);
    }

    public function test_curriculum_and_student_membership_are_checked_beyond_foreign_keys(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $this->browser($this->admin());
        $this->postJson('/api/v1/course-offerings', ['course_id' => $b['course'], 'section_id' => $a['section'], 'semester_id' => $a['semester']])->assertUnprocessable();
        $this->postJson('/api/v1/course-enrollments', ['course_offering_id' => $a['offering'], 'student_id' => $b['student']->id])->assertUnprocessable();
        $this->postJson('/api/v1/section-memberships', ['student_program_enrollment_id' => $b['admission'], 'section_id' => $a['section'], 'semester_id' => $a['semester']])->assertUnprocessable();
    }

    public function test_duplicate_associations_return_conflict_and_referenced_curriculum_cannot_be_deleted(): void
    {
        $f = AcademicFixture::create();
        $this->browser($this->admin());
        $this->postJson('/api/v1/course-enrollments', ['course_offering_id' => $f['offering'], 'student_id' => $f['student']->id])->assertStatus(409);
        $this->deleteJson('/api/v1/program-courses/'.$f['mapping'])->assertStatus(409);
        $this->deleteJson('/api/v1/section-memberships/'.$f['membership'])->assertStatus(409);
        $this->deleteJson('/api/v1/semesters/'.$f['semester'])->assertStatus(409);
    }

    public function test_closed_offering_rejects_new_enrollment_and_keeps_existing_history(): void
    {
        $f = AcademicFixture::create();
        $this->browser($this->admin());
        $this->patchJson('/api/v1/course-offerings/'.$f['offering'], ['status' => 'closed'])->assertOk();
        $this->postJson('/api/v1/course-enrollments', ['course_offering_id' => $f['offering'], 'student_id' => $f['student']->id])->assertUnprocessable();
        $this->patchJson('/api/v1/course-enrollments/'.$f['enrollment'], ['status' => 'withdrawn'])->assertOk();
        $this->getJson('/api/v1/course-enrollments/'.$f['enrollment'])->assertOk()->assertJsonPath('data.status', 'withdrawn');
    }

    public function test_sort_allowlist_and_pagination_never_generate_an_unknown_column_query(): void
    {
        $this->browser($this->admin());
        $this->getJson('/api/v1/programs?sort=password')->assertUnprocessable();
        $this->getJson('/api/v1/programs?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/programs?sort=name&direction=desc')->assertOk();
    }
}
