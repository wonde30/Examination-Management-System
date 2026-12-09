<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExaminationAttempt;
use App\Models\GradeRevision;
use App\Models\QuestionChoiceKey;
use App\Models\ResultVersion;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\ExaminationReferenceSeeder;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExaminationFixture;
use Tests\TestCase;

class SchemaIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_entire_schema_and_readiness_are_available_on_mysql(): void
    {
        $manifest = json_decode(file_get_contents(database_path('schema_manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(72, $manifest);
        foreach ($manifest as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertSame([], array_values(array_diff($columns, Schema::getColumnListing($table))), $table);
        }
        $this->getJson('/api/v1/ready')->assertOk()->assertJsonPath('data.status', 'ready');
    }

    public function test_reference_seeding_is_repeatable_and_has_no_accounts_or_automatic_grants(): void
    {
        $this->seed(ExaminationReferenceSeeder::class);
        $this->seed(ExaminationReferenceSeeder::class);
        $this->assertDatabaseCount('roles', 8);
        $this->assertDatabaseCount('question_types', 5);
        $this->assertDatabaseCount('permissions', 39);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('permission_role', 0);
        $this->assertDatabaseCount('grading_bands', 0);
    }

    public function test_profile_primary_key_and_normalized_student_relationship_work(): void
    {
        $f = ExaminationFixture::create();
        $profile = StudentProfile::query()->with('user')->findOrFail($f['student']->id);
        $this->assertSame('user_id', $profile->getKeyName());
        $this->assertSame($f['student']->id, $profile->user->id);
        $attempt = ExaminationAttempt::query()->with('examinationEligibility.courseEnrollment.student.user')->findOrFail($f['attempt']);
        $this->assertSame($profile->user_id, $attempt->examinationEligibility->courseEnrollment->student->user->id);
    }

    public function test_duplicate_course_enrollment_is_rejected_by_mysql(): void
    {
        $f = ExaminationFixture::create();
        $this->expectException(QueryException::class);
        DB::table('course_enrollments')->insert(['course_offering_id' => $f['offering'], 'student_id' => $f['student']->id]);
    }

    public function test_orphan_student_profile_is_rejected_by_mysql(): void
    {
        $this->expectException(QueryException::class);
        DB::table('student_profiles')->insert(['user_id' => 999999999, 'student_number' => 'ORPHAN']);
    }

    public function test_referenced_student_cannot_be_deleted(): void
    {
        $f = ExaminationFixture::create();
        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $f['student']->id)->delete();
    }

    public function test_duplicate_attempt_number_is_rejected_by_mysql(): void
    {
        $f = ExaminationFixture::create();
        $row = (array) DB::table('examination_attempts')->where('id', $f['attempt'])->first();
        unset($row['id']);
        $this->expectException(QueryException::class);
        DB::table('examination_attempts')->insert($row);
    }

    public function test_zero_duration_is_rejected_by_an_enforced_check_constraint(): void
    {
        $f = ExaminationFixture::create();
        $this->expectException(QueryException::class);
        DB::table('examination_revisions')->where('id', $f['revision'])->update(['duration_seconds' => 0]);
    }

    public function test_negative_question_mark_is_rejected_by_mysql(): void
    {
        $f = ExaminationFixture::create();
        $this->expectException(QueryException::class);
        DB::table('examination_questions')->where('id', $f['paperQuestion'])->update(['max_mark' => '-1.0000']);
    }

    public function test_reversed_academic_dates_are_rejected_by_mysql(): void
    {
        $this->expectException(QueryException::class);
        DB::table('academic_years')->insert(['code' => 'INVALID', 'starts_on' => '2026-12-01', 'ends_on' => '2026-01-01']);
    }

    public function test_duplicate_response_is_rejected_by_mysql(): void
    {
        $f = ExaminationFixture::create();
        $this->expectException(QueryException::class);
        DB::table('responses')->insert(['attempt_question_id' => $f['attemptQuestion'], 'saved_at' => now()]);
    }

    public function test_linked_result_input_does_not_switch_to_a_later_grade_revision(): void
    {
        $f = ExaminationFixture::create();
        $grade1 = DB::table('grade_revisions')->insertGetId(['response_id' => $f['response'], 'revision_no' => 1, 'score' => '6.0000', 'method' => 'automatic', 'graded_at' => now()]);
        $result = DB::table('results')->insertGetId(['examination_attempt_id' => $f['attempt']]);
        $version = DB::table('result_versions')->insertGetId(['result_id' => $result, 'version_no' => 1, 'calculated_at' => now()]);
        DB::table('result_version_grades')->insert(['result_version_id' => $version, 'grade_revision_id' => $grade1]);
        DB::table('grade_revisions')->insert(['response_id' => $f['response'], 'revision_no' => 2, 'score' => '8.0000', 'method' => 'manual', 'graded_by' => $f['instructor']->id, 'graded_at' => now()]);
        $record = ResultVersion::query()->with('grades')->findOrFail($version);
        $this->assertSame('6.0000', $record->grades->first()->score);
        $attemptRecord = ExaminationAttempt::query()->with('result.resultVersions', 'attemptQuestions.response')->findOrFail($f['attempt']);
        $this->assertSame($result, $attemptRecord->result->id);
        $this->assertSame($f['response'], $attemptRecord->attemptQuestions->first()->response->id);
        $this->assertSame(2, GradeRevision::query()->where('response_id', $f['response'])->count());
        $this->assertFalse(Schema::hasColumn('result_versions', 'raw_score'));
        $this->assertFalse(Schema::hasColumn('result_versions', 'weighted_score'));
    }

    public function test_sensitive_authentication_and_key_fields_are_hidden(): void
    {
        $f = ExaminationFixture::create();
        $data = $f['student']->toArray();
        $this->assertArrayNotHasKey('password', $data);
        $this->assertTrue(Hash::isHashed($f['student']->password));
        $this->assertArrayNotHasKey('question_option_id', QuestionChoiceKey::query()->findOrFail($f['option'])->toArray());
    }

    public function test_unreviewed_mass_assignment_is_rejected(): void
    {
        $this->expectException(MassAssignmentException::class);
        User::query()->create(['name' => 'Unsafe payload', 'email' => 'unsafe@example.test', 'password' => 'unsafe']);
    }

    public function test_create_administrator_uses_secret_entry_and_audits_without_a_password(): void
    {
        $this->seed(ExaminationReferenceSeeder::class);
        $this->artisan('exam:create-admin', ['--name' => 'Fixture Administrator', '--email' => 'fixture-admin@example.test'])
            ->expectsQuestion('Password (12+ characters, mixed case, number and symbol)', 'Fixture-Only-Strong-Password!27')
            ->expectsQuestion('Confirm password', 'Fixture-Only-Strong-Password!27')
            ->assertSuccessful();
        $user = User::query()->where('email', 'fixture-admin@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Fixture-Only-Strong-Password!27', $user->password));
        $this->assertSame('system_administrator', $user->roles()->sole()->code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bootstrap.administrator_created', 'actor_id' => $user->id]);
        $this->assertStringNotContainsString('Fixture-Only-Strong-Password!27', (string) DB::table('audit_logs')->value('metadata'));
    }

    public function test_foundation_verifier_succeeds_with_seeded_schema(): void
    {
        $this->seed(ExaminationReferenceSeeder::class);
        $this->artisan('exam:verify')->assertSuccessful();
    }
}
