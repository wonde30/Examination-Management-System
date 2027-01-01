<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

class IctGovernanceIntegrityTest extends BatchTwoTestCase
{
    public function test_expired_acting_role_and_direct_grant_are_denied_until_future_expiry(): void
    {
        $f = AcademicFixture::create('ICT-EXP');
        $this->capability('department_head', 'programs.view');

        $roleUser = User::factory()->create();
        $assignment = $this->role($roleUser, 'department_head', 'unit', [$f['department']]);
        $this->browser($roleUser);
        $this->getJson('/api/v1/programs')->assertOk();
        DB::table('role_user')->where('id', $assignment)->update(['expires_at' => '2026-01-01 00:00:00.000000']);
        $this->browser($roleUser);
        $this->getJson('/api/v1/programs')->assertForbidden();
        DB::table('role_user')->where('id', $assignment)->update(['expires_at' => '2030-01-01 00:00:00.000000']);
        $this->browser($roleUser);
        $this->getJson('/api/v1/programs')->assertOk();

        $admin = $this->admin();
        $grantUser = User::factory()->create();
        $permission = DB::table('permissions')->where('code', 'programs.view')->firstOrFail();
        $grant = DB::table('user_permission_grants')->insertGetId(['user_id' => $grantUser->id, 'permission_id' => $permission->id, 'scope_mode' => 'unit', 'granted_by' => $admin->id, 'expires_at' => '2030-01-01 00:00:00.000000']);
        DB::table('permission_grant_units')->insert(['user_permission_grant_id' => $grant, 'academic_unit_id' => $f['department']]);
        DB::table('user_permission_grants')->where('id', $grant)->update(['expires_at' => '2026-01-01 00:00:00.000000']);
        $this->browser($grantUser);
        $this->getJson('/api/v1/programs')->assertForbidden();
        DB::table('user_permission_grants')->where('id', $grant)->update(['expires_at' => '2030-01-01 00:00:00.000000']);
        $this->browser($grantUser);
        $this->getJson('/api/v1/programs')->assertOk();
    }

    public function test_eligibility_is_frozen_once_attempted_unless_a_global_override_reason_is_supplied(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create('ICT-FRZ');
        $payload = ['course_enrollment_id' => $f['enrollment'], 'status' => 'ineligible', 'reason' => 'Administrative revocation attempt'];

        $this->browser($f['student']);
        $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk();

        $this->browser($f['instructor']);
        $this->putJson('/api/v1/examinations/'.$f['examination'].'/eligibilities', $payload)->assertStatus(409);

        $this->browser($this->admin());
        $this->putJson('/api/v1/examinations/'.$f['examination'].'/eligibilities', $payload + ['override_reason' => 'Registrar-recorded late withdrawal, approved by the examinations office.'])->assertOk();
        $row = DB::table('audit_logs')->where('action', 'examinations.eligibility_decided')->where('subject_key', (string) $f['eligibility'])->latest('id')->first();
        $this->assertNotNull($row);
        $meta = json_decode((string) $row->metadata, true);
        $this->assertIsArray($meta);
        $this->assertTrue($meta['frozen_override'] === true);
        $this->assertStringContainsString('withdrawal', (string) $meta['override_reason']);
        $this->assertDatabaseHas('examination_eligibilities', ['id' => $f['eligibility'], 'status' => 'ineligible']);
    }

    public function test_lab_ip_allowlist_blocks_outside_clients_and_audit_flags_ip_changes(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create('ICT-IP');
        DB::table('examination_revisions')->where('id', $f['revision'])->update(['allowed_ip_cidrs' => json_encode(['127.0.0.1/32'])]);

        $this->browser($f['student']);
        $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk();
        $attempt = DB::table('examination_attempts')->where('examination_eligibility_id', $f['eligibility'])->latest('id')->firstOrFail();
        $this->assertNotNull($attempt->started_ip_address);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attempts.started', 'subject_key' => (string) $attempt->id]);

        DB::table('examination_revisions')->where('id', $f['revision'])->update(['allowed_ip_cidrs' => json_encode(['203.0.113.0/24'])]);
        $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 1])->assertStatus(403);

        DB::table('examination_revisions')->where('id', $f['revision'])->update(['allowed_ip_cidrs' => json_encode(['127.0.0.1/32'])]);
        DB::table('examination_attempts')->where('id', $attempt->id)->update(['started_ip_address' => '10.0.0.9']);
        $this->getJson('/api/v1/student/attempts/'.$attempt->id)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'attempts.read', 'subject_key' => (string) $attempt->id]);
        $meta = json_decode((string) DB::table('audit_logs')->where('action', 'attempts.read')->where('subject_key', (string) $attempt->id)->latest('id')->value('metadata'), true);
        $this->assertIsArray($meta);
        $this->assertSame('127.0.0.1', $meta['ip_address']);
        $this->assertTrue($meta['ip_changed'] === true);
    }

    public function test_student_login_invalidates_prior_active_sessions(): void
    {
        $password = 'IctSingle-Session1!';
        $student = User::factory()->create(['password' => Hash::make($password)]);
        DB::table('student_profiles')->insert(['user_id' => $student->id, 'student_number' => 'ICT-SESS']);
        $this->role($student, 'student', 'self');
        $previousVersion = (int) $student->auth_version;
        DB::table('sessions')->insert(['id' => 'ict-stale-session', 'user_id' => $student->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'Old device', 'payload' => base64_encode('stale'), 'last_activity' => time() - 3600]);

        $this->postJson('/api/v1/auth/login', ['email' => $student->email, 'password' => $password])->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'ict-stale-session']);
        if (config('session.driver') === 'database') {
            $this->assertSame(1, DB::table('sessions')->where('user_id', $student->id)->count());
        }
        $this->assertSame($previousVersion + 1, (int) DB::table('users')->where('id', $student->id)->value('auth_version'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_id' => $student->id]);

        // Any session that still carries the pre-login auth_version is rejected as unauthenticated.
        $student->refresh();
        $this->actingAs($student, 'web')->withSession(['auth_version' => $previousVersion]);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->browser($student);
        $this->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_csv_course_enrollment_import_reports_duplicates_errors_and_denies_out_of_scope_actors(): void
    {
        $f = AcademicFixture::create('ICT-CSV');
        $this->role($f['instructor'], 'instructor', 'assigned');
        $this->capability('instructor', 'course_enrollments.manage');

        $extra = User::factory()->create();
        DB::table('student_profiles')->insert(['user_id' => $extra->id, 'student_number' => 'ICT-CSV-2']);
        $admission = DB::table('student_program_enrollments')->insertGetId(['student_id' => $extra->id, 'program_id' => $f['program'], 'entry_year' => 2026]);
        DB::table('section_memberships')->insert(['student_program_enrollment_id' => $admission, 'section_id' => $f['section'], 'semester_id' => $f['semester']]);

        $csv = "email,section_code\n".$extra->email.",ICT-CSV-SEC\n".$extra->email.",ICT-CSV-SEC\n".$f['student']->email.",ICT-CSV-SEC\nunknown.ict@example.test,ICT-CSV-SEC\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);
        $uri = '/api/v1/course-offerings/'.$f['offering'].'/enrollments/import';

        $this->browser($f['instructor']);
        $this->post($uri, ['file' => $file], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonCount(1, 'data.imported')
            ->assertJsonCount(2, 'data.skipped')
            ->assertJsonCount(1, 'data.errors')
            ->assertJsonPath('data.imported.0', $extra->id);
        $this->assertDatabaseHas('course_enrollments', ['course_offering_id' => $f['offering'], 'student_id' => $extra->id, 'status' => 'active']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'course-enrollments.imported', 'subject_key' => (string) $f['offering']]);

        $blocked = UploadedFile::fake()->createWithContent('roster.csv', $csv);
        $this->browser($f['student']);
        $this->post($uri, ['file' => $blocked], ['Accept' => 'application/json'])->assertForbidden();
    }
}
