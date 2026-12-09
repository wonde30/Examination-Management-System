<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\GradingWorkspace;
use App\Services\ResultMath;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

class BatchElevenResultsWorkspaceTest extends BatchTwoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
    }

    private function grant(User $user, string $code, string $mode = 'global', array $units = []): void
    {
        $id = DB::table('user_permission_grants')->insertGetId(['user_id' => $user->id, 'permission_id' => DB::table('permissions')->where('code', $code)->value('id'), 'scope_mode' => $mode, 'granted_by' => $this->admin()->id]);
        foreach ($units as $unit) {
            DB::table('permission_grant_units')->insert(['user_permission_grant_id' => $id, 'academic_unit_id' => $unit]);
        }
    }

    private function closed(string $tag = 'A'): array
    {
        $f = DeliveryFixture::create($tag);
        $this->browser($f['student']);
        $a = $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt.id');
        $this->postJson('/api/v1/student/attempts/'.$a.'/submit')->assertOk();
        $f['attempt'] = $a;

        return $f;
    }

    private function graded(string $tag = 'A'): array
    {
        $f = $this->closed($tag);
        $this->browser($f['instructor']);
        $script = $this->getJson('/api/v1/grading/attempts/'.$f['attempt'])->assertOk()->json('data');
        foreach ($script['questions'] as $q) {
            if ($q['grading_mode'] === 'manual') {
                $this->postJson('/api/v1/grading/attempts/'.$f['attempt'].'/manual', ['attempt_question_id' => $q['attempt_question_id'], 'expected_grade_revision' => 0, 'score' => '7.1234', 'feedback' => 'PrivateMarkerFeedback'])->assertCreated();
                $f['manual_question'] = $q['attempt_question_id'];
            }
        }
        $f['version'] = $this->postJson('/api/v1/grading/attempts/'.$f['attempt'].'/result-versions', ['expected_version_no' => 0])->assertOk()->json('data');

        return $f;
    }

    public function test_discovery_and_script_actions_do_not_borrow_a_global_scope_from_other_permissions(): void
    {
        $a = $this->closed('A');
        $b = $this->closed('B');
        $user = User::factory()->create();
        $this->grant($user, 'grading.view');
        foreach (['grading.manual', 'grading.override', 'question_bank.keys', 'students.view', 'results.view', 'results.calculate'] as $p) {
            $this->grant($user, $p, 'unit', [$a['department']]);
        }
        $this->browser($user);
        $items = collect($this->getJson('/api/v1/grading/attempts')->assertOk()->json('data'))->keyBy('id');
        $this->assertCount(2, $items);
        $this->assertTrue($items[$a['attempt']]['capabilities']['calculate']);
        $this->assertNotNull($items[$a['attempt']]['student']);
        $this->assertFalse($items[$b['attempt']]['capabilities']['view_results']);
        $this->assertFalse($items[$b['attempt']]['capabilities']['calculate']);
        $this->assertNull($items[$b['attempt']]['student']);
        $this->getJson('/api/v1/results/attempts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['attempt']);
        $this->getJson('/api/v1/results/attempts/'.$b['attempt'])->assertNotFound();
        $this->getJson('/api/v1/grading/attempts/'.$a['attempt'])->assertOk()->assertJsonPath('data.capabilities.manual', true)->assertJsonPath('data.questions.0.capabilities.keys', true);
        $this->getJson('/api/v1/grading/attempts/'.$b['attempt'])->assertOk()->assertJsonPath('data.capabilities.manual', false)->assertJsonPath('data.capabilities.correct', false)->assertJsonPath('data.questions.0.capabilities.keys', false);
    }

    public function test_result_only_discovery_needs_no_script_attempt_or_exam_read_permission_and_rejects_unbounded_inputs(): void
    {
        $f = $this->closed();
        $user = User::factory()->create();
        $this->grant($user, 'results.view', 'unit', [$f['department']]);
        $this->browser($user);
        $r = $this->getJson('/api/v1/results/attempts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.capabilities.view_script', false)->assertJsonPath('data.0.student', null)->assertJsonPath('data.0.graded_question_count', null);
        $this->assertStringNotContainsString('Private fixture', $r->getContent());
        $this->getJson('/api/v1/grading/attempts')->assertForbidden();
        $this->getJson('/api/v1/grading/attempts/'.$f['attempt'])->assertForbidden();
        $this->getJson('/api/v1/results/attempts?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/results/attempts?student_id='.$f['student']->id)->assertUnprocessable();
        $this->browser($f['student']);
        $this->getJson('/api/v1/results/attempts')->assertForbidden();
        $ict = User::factory()->create();
        $this->role($ict, 'ict_support_officer', 'global');
        $this->browser($ict);
        $this->getJson('/api/v1/results/attempts')->assertForbidden();
    }

    public function test_script_hints_do_not_embed_keys_and_live_or_voided_attempts_are_not_discovered(): void
    {
        $f = $this->closed();
        $this->browser($f['instructor']);
        $r = $this->getJson('/api/v1/grading/attempts/'.$f['attempt'])->assertOk()->assertJsonPath('data.capabilities.manual', true);
        $this->assertStringNotContainsString('NeverDeliverRestrictedExplanation', $r->getContent());
        $this->assertStringNotContainsString('is_correct', $r->getContent());
        $this->assertStringNotContainsString('correct_answer', $r->getContent());
        DB::table('examination_attempts')->where('id', $f['attempt'])->update(['status' => 'in_progress', 'submitted_at' => null]);
        $this->getJson('/api/v1/grading/attempts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/grading/attempts/'.$f['attempt'])->assertConflict();
        DB::table('examination_attempts')->where('id', $f['attempt'])->update(['status' => 'voided']);
        $this->getJson('/api/v1/results/attempts')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_review_hints_and_server_writes_exclude_the_calculator_and_every_selected_manual_grader(): void
    {
        $f = $this->graded();
        $id = $f['version']['id'];
        $this->postJson('/api/v1/result-versions/'.$id.'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->getJson('/api/v1/result-versions/'.$id)->assertOk()->assertJsonPath('data.review_independent', false)->assertJsonPath('data.capabilities.review', false);
        $this->postJson('/api/v1/result-versions/'.$id.'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertForbidden();
        $this->browser($f['reviewer']);
        $this->getJson('/api/v1/result-versions/'.$id)->assertOk()->assertJsonPath('data.review_independent', true)->assertJsonPath('data.capabilities.review', true)->assertJsonPath('data.title', 'Synthetic delivery paper');
        $this->postJson('/api/v1/result-versions/'.$id.'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $this->getJson('/api/v1/result-versions/'.$id)->assertOk()->assertJsonPath('data.capabilities.publish', true)->assertJsonPath('data.capabilities.review', false);
    }

    public function test_global_result_read_does_not_widen_unit_review_or_publication_actions(): void
    {
        $a = $this->graded('A');
        $b = $this->graded('B');
        foreach ([$a, $b] as $f) {
            $this->browser($f['instructor']);
            $this->postJson('/api/v1/result-versions/'.$f['version']['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        }
        $user = User::factory()->create();
        $this->grant($user, 'results.view');
        foreach (['results.review', 'results.publish', 'results.revoke'] as $p) {
            $this->grant($user, $p, 'unit', [$a['department']]);
        }
        $this->browser($user);
        $this->getJson('/api/v1/result-versions/'.$a['version']['id'])->assertOk()->assertJsonPath('data.capabilities.review', true);
        $this->getJson('/api/v1/result-versions/'.$b['version']['id'])->assertOk()->assertJsonPath('data.capabilities.review', false);
        $this->postJson('/api/v1/result-versions/'.$b['version']['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertNotFound();
    }

    public function test_old_publication_and_revocation_hints_remain_correct_after_a_correction_and_new_draft(): void
    {
        $f = $this->graded();
        $id = $f['version']['id'];
        $this->postJson('/api/v1/result-versions/'.$id.'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$id.'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $old = $this->postJson('/api/v1/result-versions/'.$id.'/publish', ['expected_status' => 'approved'])->assertOk()->json('data');
        $this->browser($f['instructor']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt'].'/corrections', ['attempt_question_id' => $f['manual_question'], 'expected_grade_revision' => 1, 'score' => '9.9999', 'reason' => 'Checked correction'])->assertCreated();
        $new = $this->postJson('/api/v1/grading/attempts/'.$f['attempt'].'/result-versions', ['expected_version_no' => 1])->assertOk()->json('data');
        $this->assertNotSame($old['raw_score'], $new['raw_score']);
        $this->browser($f['student']);
        $this->getJson('/api/v1/student/results/'.$old['result_id'])->assertOk()->assertJsonPath('data.raw_score', $old['raw_score'])->assertJsonMissingPath('data.capabilities')->assertJsonMissingPath('data.source_grades_current')->assertJsonMissingPath('data.questions')->assertJsonMissingPath('data.feedback');
        $this->browser($f['reviewer']);
        $this->getJson('/api/v1/result-versions/'.$id)->assertOk()->assertJsonPath('data.is_latest', false)->assertJsonPath('data.source_grades_current', false)->assertJsonPath('data.capabilities.revoke', true)->assertJsonPath('data.capabilities.publish', false);
        $this->postJson('/api/v1/result-versions/'.$id.'/revoke', ['expected_status' => 'published', 'reason' => 'Authorized review'])->assertOk();
        $this->getJson('/api/v1/result-versions/'.$id)->assertOk()->assertJsonPath('data.capabilities.publish', false)->assertJsonPath('data.capabilities.revoke', false);
        $this->browser($f['student']);
        $this->getJson('/api/v1/student/results/'.$old['result_id'])->assertNotFound();
    }

    public function test_discovery_metadata_query_count_does_not_grow_with_page_rows(): void
    {
        $f = $this->closed();
        $actor = $this->admin();
        $source = DB::table('examination_attempts')->where('id', $f['attempt'])->first();
        for ($n = 2; $n <= 20; $n++) {
            DB::table('examination_attempts')->insert(['examination_eligibility_id' => $source->examination_eligibility_id, 'examination_revision_id' => $source->examination_revision_id, 'attempt_no' => $n, 'status' => 'submitted', 'started_at' => $source->started_at, 'deadline_at' => $source->deadline_at, 'submitted_at' => $source->submitted_at]);
        }
        $all = DB::table('examination_attempts')->get();
        $counts = [];
        foreach ([$all->take(1), $all] as $rows) {
            app(AccessControl::class)->clearRequestCache();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $items = app(GradingWorkspace::class)->records($actor, $rows);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertCount($rows->count(), $items);
        }
        $this->assertLessThanOrEqual($counts[0] + 1, $counts[1]);
    }

    public function test_result_math_batches_latest_grade_checks_without_changing_pinned_totals(): void
    {
        $f = $this->graded();
        $id = $f['version']['id'];
        DB::enableQueryLog();
        DB::flushQueryLog();
        $m = app(ResultMath::class)->forVersion($id);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame('21.3702', $m['raw_score']);
        $this->assertSame('50.0000', $m['total_possible']);
        $this->assertTrue($m['source_grades_current']);
        $this->assertLessThanOrEqual(8, $count);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt'].'/corrections', ['attempt_question_id' => $f['manual_question'], 'expected_grade_revision' => 1, 'score' => '8.0000', 'reason' => 'Verified input change'])->assertCreated();
        $after = app(ResultMath::class)->forVersion($id);
        $this->assertSame($m['raw_score'], $after['raw_score']);
        $this->assertFalse($after['source_grades_current']);
    }
}
