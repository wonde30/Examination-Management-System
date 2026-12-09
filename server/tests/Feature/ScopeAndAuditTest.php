<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;

class ScopeAndAuditTest extends BatchTwoTestCase
{
    public function test_department_and_college_scope_lists_and_direct_ids_do_not_leak_other_units(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $head = User::factory()->create();
        $this->role($head, 'department_head', 'unit', [$a['department']]);
        $this->browser($head);
        $this->getJson('/api/v1/courses')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['course']);
        $this->getJson('/api/v1/course-offerings/'.$b['offering'])->assertNotFound();
        $dean = User::factory()->create();
        $this->role($dean, 'academic_dean', 'unit', [$a['college']]);
        $this->browser($dean);
        $this->getJson('/api/v1/students')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_permission_cannot_borrow_a_global_scope_from_a_different_role(): void
    {
        $a = AcademicFixture::create('A');
        AcademicFixture::create('B');
        $user = User::factory()->create();
        $this->role($user, 'examination_officer', 'unit', [$a['department']]);
        $this->role($user, 'ict_support_officer', 'global');
        $this->browser($user);
        $this->getJson('/api/v1/courses')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_student_only_sees_own_profile_and_enrollments(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $this->role($a['student'], 'student', 'self');
        $this->browser($a['student']);
        $this->getJson('/api/v1/students')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $a['student']->id);
        $this->getJson('/api/v1/students/'.$b['student']->id)->assertNotFound();
        $this->getJson('/api/v1/course-enrollments')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/course-offerings/'.$b['offering'])->assertNotFound();
        $this->postJson('/api/v1/courses', ['name' => 'Unauthorized'])->assertForbidden();
    }

    public function test_instructor_scope_uses_assignments_and_does_not_reveal_student_email(): void
    {
        $a = AcademicFixture::create('A');
        AcademicFixture::create('B');
        $this->role($a['instructor'], 'instructor', 'assigned');
        $this->browser($a['instructor']);
        $this->getJson('/api/v1/course-offerings')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/students')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.email');
        $this->getJson('/api/v1/instructors')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $a['instructor']->id);
    }

    public function test_unit_manager_cannot_write_to_another_unit_even_with_valid_foreign_keys(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $head = User::factory()->create();
        $this->capability('department_head', 'courses.manage');
        $this->role($head, 'department_head', 'unit', [$a['department']]);
        $this->browser($head);
        $this->postJson('/api/v1/courses', ['academic_unit_id' => $b['department'], 'code' => 'ATTACK', 'name' => 'Attack'])->assertNotFound();
        $this->patchJson('/api/v1/courses/'.$b['course'], ['name' => 'Attack'])->assertNotFound();
        $this->postJson('/api/v1/courses', ['academic_unit_id' => $a['department'], 'code' => 'VALID', 'name' => 'Fixture allowed'])->assertCreated();
    }

    public function test_audit_is_read_only_scoped_and_retains_deleted_association_evidence(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $admin = $this->admin();
        $this->browser($admin);
        $this->patchJson('/api/v1/courses/'.$a['course'], ['name' => 'Audited A'])->assertOk();
        $this->patchJson('/api/v1/courses/'.$b['course'], ['name' => 'Audited B'])->assertOk();
        $this->deleteJson('/api/v1/instructor-assignments/'.$a['assignment'])->assertOk();
        $deleted = DB::table('audit_logs')->where('action', 'instructor-assignments.deleted')->value('id');
        $other = DB::table('audit_logs')->where('action', 'courses.updated')->where('subject_key', (string) $b['course'])->value('id');
        $auditor = User::factory()->create();
        $this->role($auditor, 'auditor_quality_assurance', 'unit', [$a['department']]);
        $this->browser($auditor);
        $this->getJson('/api/v1/audit-logs/'.$deleted)->assertOk()->assertJsonPath('data.action', 'instructor-assignments.deleted');
        $this->getJson('/api/v1/audit-logs/'.$other)->assertNotFound();
        $this->getJson('/api/v1/audit-logs?to=2026-12-31')->assertOk();
        $this->postJson('/api/v1/audit-logs', ['action' => 'fake'])->assertStatus(405);
        $this->patchJson('/api/v1/courses/'.$a['course'], ['name' => 'Forbidden'])->assertForbidden();
    }

    public function test_unit_scoped_officer_can_enroll_only_a_student_with_matching_membership(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $officer = User::factory()->create();
        $this->role($officer, 'examination_officer', 'unit', [$a['department']]);
        $this->browser($officer);
        $this->postJson('/api/v1/course-enrollments', ['course_offering_id' => $b['offering'], 'student_id' => $b['student']->id])->assertNotFound();
        $this->postJson('/api/v1/course-enrollments', ['course_offering_id' => $a['offering'], 'student_id' => $b['student']->id])->assertUnprocessable();
    }
}
