<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\AttemptPresenter;
use App\Services\AutomaticGrading;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;
use Tests\Support\ExaminationFixture;

class BatchTenDeliveryWorkspaceTest extends BatchTwoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
    }

    private function grant(User $user, string $code, string $mode, array $units = []): void
    {
        $id = DB::table('user_permission_grants')->insertGetId(['user_id' => $user->id, 'permission_id' => DB::table('permissions')->where('code', $code)->value('id'), 'scope_mode' => $mode, 'granted_by' => $this->admin()->id]);
        foreach ($units as $unit) {
            DB::table('permission_grant_units')->insert(['user_permission_grant_id' => $id, 'academic_unit_id' => $unit]);
        }
        app(AccessControl::class)->clearRequestCache();
    }

    public function test_monitoring_discovery_requires_only_its_own_exact_capability_scope(): void
    {
        $a = DeliveryFixture::create('A');
        $b = DeliveryFixture::create('B');
        $user = User::factory()->create();
        $this->grant($user, 'attempts.view', 'unit', [$a['department']]);
        $this->browser($user);
        $this->getJson('/api/v1/attempt-examinations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['examination'])->assertJsonMissingPath('data.0.instructions')->assertJsonMissingPath('data.0.questions');
        $this->getJson('/api/v1/examinations')->assertForbidden();
        $this->getJson('/api/v1/examinations/'.$b['examination'].'/attempts')->assertNotFound();
    }

    public function test_monitoring_identity_and_void_hints_never_borrow_an_unrelated_global_grant(): void
    {
        $a = DeliveryFixture::create('A');
        $b = DeliveryFixture::create('B');
        $this->browser($a['student']);
        $one = $this->postJson('/api/v1/student/examinations/'.$a['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt.id');
        $this->browser($b['student']);
        $two = $this->postJson('/api/v1/student/examinations/'.$b['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt.id');
        $user = User::factory()->create();
        $this->grant($user, 'attempts.view', 'global');
        $this->grant($user, 'attempts.void', 'unit', [$a['department']]);
        $this->grant($user, 'students.view', 'unit', [$a['department']]);
        $this->browser($user);
        $r = $this->getJson('/api/v1/attempts/'.$one)->assertOk()->assertJsonPath('data.capabilities.void', true)->assertJsonPath('data.student.id', $a['student']->id)->assertJsonMissingPath('data.student.email');
        $this->assertStringNotContainsString('NeverDeliverRestrictedExplanation', $r->getContent());
        $this->getJson('/api/v1/attempts/'.$two)->assertOk()->assertJsonPath('data.capabilities.void', false)->assertJsonPath('data.student', null)->assertJsonMissingPath('data.questions')->assertJsonMissingPath('data.instructions')->assertJsonMissingPath('data.answers');
        $this->postJson('/api/v1/attempts/'.$two.'/void', ['reason' => 'Cross-unit bypass'])->assertNotFound();
    }

    public function test_receipt_batches_match_individual_receipts_without_query_growth_per_row(): void
    {
        $f = ExaminationFixture::create();
        $source = DB::table('examination_attempts')->where('id', $f['attempt'])->first();
        for ($number = 2; $number <= 20; $number++) {
            DB::table('examination_attempts')->insert(['examination_eligibility_id' => $source->examination_eligibility_id, 'examination_revision_id' => $source->examination_revision_id, 'attempt_no' => $number, 'status' => 'submitted', 'started_at' => $source->started_at, 'deadline_at' => $source->deadline_at, 'submitted_at' => $source->deadline_at]);
        }
        $attempts = DB::table('examination_attempts')->get();
        $presenter = app(AttemptPresenter::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $batch = $presenter->receipts($attempts);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(4, $queries);
        foreach ($attempts as $i => $attempt) {
            $this->assertEquals($presenter->receipt($attempt), $batch[$i]);
        }
    }

    public function test_student_schedule_counts_and_resume_identity_are_preserved_after_batch_query_optimization(): void
    {
        $f = DeliveryFixture::create();
        $this->browser($f['student']);
        $id = $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt.id');
        $this->getJson('/api/v1/student/examinations')->assertOk()->assertJsonPath('data.0.attempt_count', 1)->assertJsonPath('data.0.active_attempt_id', $id);
        $this->getJson('/api/v1/student/attempts')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonMissingPath('data.0.questions')->assertJsonMissingPath('data.0.student');
        $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->assertJsonPath('data.resumed', true)->assertJsonPath('data.attempt.id', $id);
    }

    public function test_void_hints_disappear_for_terminal_expired_or_graded_attempts(): void
    {
        $f = ExaminationFixture::create();
        $admin = $this->admin();
        $this->browser($admin);
        $this->getJson('/api/v1/attempts/'.$f['attempt'])->assertOk()->assertJsonPath('data.capabilities.void', true);
        DB::table('examination_attempts')->where('id', $f['attempt'])->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->getJson('/api/v1/attempts/'.$f['attempt'])->assertOk()->assertJsonPath('data.capabilities.void', false);
        app(AutomaticGrading::class)->forAttempt(DB::table('examination_attempts')->where('id', $f['attempt'])->first(), $admin);
        DB::table('examination_attempts')->where('id', $f['attempt'])->update(['status' => 'in_progress']);
        $this->getJson('/api/v1/attempts/'.$f['attempt'])->assertOk()->assertJsonPath('data.capabilities.void', false);
        $this->travelTo(Carbon::parse('2026-03-01 11:00:00', 'UTC'));
        $this->getJson('/api/v1/attempts/'.$f['attempt'])->assertOk()->assertJsonPath('data.capabilities.void', false)->assertJsonPath('data.deadline_elapsed', true);
    }

    public function test_students_and_default_ict_have_no_monitoring_discovery_or_other_students_attempt_access(): void
    {
        $f = DeliveryFixture::create();
        $this->browser($f['student']);
        $id = $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt.id');
        $this->getJson('/api/v1/attempt-examinations')->assertForbidden();
        $other = User::factory()->create();
        DB::table('student_profiles')->insert(['user_id' => $other->id, 'student_number' => 'OTHER']);
        $this->role($other, 'student', 'self');
        $this->browser($other);
        $this->getJson('/api/v1/student/attempts/'.$id)->assertNotFound();
        $ict = User::factory()->create();
        $this->role($ict, 'ict_support_officer', 'global');
        $this->browser($ict);
        $this->getJson('/api/v1/attempt-examinations')->assertForbidden();
    }
}
