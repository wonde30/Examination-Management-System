<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\BatchFivePermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

class BatchFiveGradingTest extends BatchTwoTestCase
{
    private array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $this->f = DeliveryFixture::create();
        $this->browser($this->f['student']);
    }

    private function start(): array
    {
        return $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt');
    }

    private function questions(array $a): array
    {
        $out = [];
        foreach ($this->getJson('/api/v1/student/attempts/'.$a['id'])->assertOk()->json('data.questions') as $q) {
            $out[$q['type']] = $q;
        }

        return $out;
    }

    private function closed(bool $answered = true): array
    {
        $a = $this->start();
        $q = $this->questions($a);
        if ($answered) {
            $rows = [];
            foreach (['mcq' => [$q['mcq']['options'][0]['id']], 'true_false' => false, 'matching' => [['left_item_id' => $q['matching']['left'][0]['id'], 'right_item_id' => $q['matching']['right'][1]['id']]], 'short_answer' => 'Synthetic short answer', 'essay' => 'PrivateEssayNeverInResultDTO'] as $type => $answer) {
                $rows[] = ['attempt_question_id' => $q[$type]['attempt_question_id'], 'expected_save_revision' => 0, 'answer' => $answer];
            }$this->putJson('/api/v1/student/attempts/'.$a['id'].'/answers', ['answers' => $rows])->assertOk();
        }
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertOk();

        return ['attempt' => $a, 'questions' => $q];
    }

    private function graded(): array
    {
        $f = $this->closed();
        $this->browser($this->f['instructor']);
        foreach (['matching' => '10.0000', 'short_answer' => '8.0000', 'essay' => '7.0000'] as $type => $score) {
            $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/manual', ['attempt_question_id' => $f['questions'][$type]['attempt_question_id'], 'expected_grade_revision' => 0, 'score' => $score, 'feedback' => 'Restricted marking feedback'])->assertCreated();
        }

        return $f;
    }

    private function calculate(array $f, int $expected = 0): array
    {
        $this->browser($this->f['instructor']);

        return $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => $expected])->assertOk()->json('data');
    }

    private function published(array $f): array
    {
        $v = $this->calculate($f);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();

        return $this->postJson('/api/v1/result-versions/'.$v['id'].'/publish', ['expected_status' => 'approved'])->assertOk()->json('data');
    }

    public function test_submission_automatically_grades_mcq_and_false_and_keeps_manual_questions_pending(): void
    {
        $f = $this->closed();
        $this->assertDatabaseCount('grade_revisions', 2);
        $this->assertDatabaseHas('grade_revisions', ['score' => '10.0000', 'method' => 'automatic', 'graded_by' => null]);
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/automatic')->assertOk()->assertJsonPath('data.created_grades', 0)->assertJsonPath('data.existing_grades_preserved', 2)->assertJsonPath('data.manual_questions', 3);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => 0])->assertUnprocessable();
        $this->assertDatabaseCount('results', 0);
    }

    public function test_unanswered_objective_questions_get_zero_without_inventing_a_boolean_answer(): void
    {
        $this->closed(false);
        $this->assertDatabaseCount('grade_revisions', 2);
        $this->assertSame(2, DB::table('grade_revisions')->where('score', '0.0000')->count());
        $this->assertDatabaseCount('response_booleans', 0);
        $this->assertDatabaseCount('response_choices', 0);
        $this->assertDatabaseCount('responses', 2);
    }

    public function test_manual_grades_are_scoped_bounded_and_existing_marks_need_reasoned_corrections(): void
    {
        $f = $this->closed();
        $this->browser($this->f['instructor']);
        $url = '/api/v1/grading/attempts/'.$f['attempt']['id'].'/manual';
        $q = $f['questions']['essay']['attempt_question_id'];
        $this->postJson($url, ['attempt_question_id' => $q, 'expected_grade_revision' => 0, 'score' => '10.0001'])->assertUnprocessable();
        $this->postJson($url, ['attempt_question_id' => $q, 'expected_grade_revision' => 0, 'score' => '-1'])->assertUnprocessable();
        $this->postJson($url, ['attempt_question_id' => $q, 'expected_grade_revision' => 0, 'score' => '7.0000'])->assertCreated();
        $this->postJson($url, ['attempt_question_id' => $q, 'expected_grade_revision' => 1, 'score' => '8.0000'])->assertStatus(409);
        $correct = '/api/v1/grading/attempts/'.$f['attempt']['id'].'/corrections';
        $this->postJson($correct, ['attempt_question_id' => $q, 'expected_grade_revision' => 1, 'score' => '8'])->assertUnprocessable();
        $this->postJson($correct, ['attempt_question_id' => $q, 'expected_grade_revision' => 1, 'score' => '8', 'reason' => 'Verified correction'])->assertCreated()->assertJsonPath('data.revision_no', 2);
        $this->postJson($correct, ['attempt_question_id' => $q, 'expected_grade_revision' => 1, 'score' => '9', 'reason' => 'Stale'])->assertStatus(409);
    }

    public function test_objective_override_is_preserved_by_repeated_automatic_grading(): void
    {
        $f = $this->closed();
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/corrections', ['attempt_question_id' => $f['questions']['mcq']['attempt_question_id'], 'expected_grade_revision' => 1, 'score' => '3.0000', 'reason' => 'Authorized correction'])->assertCreated();
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/automatic')->assertOk()->assertJsonPath('data.created_grades', 0);
        $this->assertDatabaseCount('grade_revisions', 3);
        $this->assertDatabaseHas('grade_revisions', ['revision_no' => 2, 'score' => '3.0000', 'method' => 'manual']);
    }

    public function test_live_or_voided_attempts_cannot_be_graded_or_calculated(): void
    {
        $a = $this->start();
        $q = $this->questions($a);
        $this->browser($this->f['reviewer']);
        $this->getJson('/api/v1/grading/attempts/'.$a['id'])->assertStatus(409);
        $this->postJson('/api/v1/grading/attempts/'.$a['id'].'/automatic')->assertStatus(409);
        $this->postJson('/api/v1/grading/attempts/'.$a['id'].'/result-versions', ['expected_version_no' => 0])->assertStatus(409);
        $this->postJson('/api/v1/attempts/'.$a['id'].'/void', ['reason' => 'Synthetic incident'])->assertOk();
        $this->postJson('/api/v1/grading/attempts/'.$a['id'].'/automatic')->assertStatus(409);
        $this->assertDatabaseCount('grade_revisions', 0);
    }

    public function test_full_result_calculation_review_and_publication_uses_exact_inputs(): void
    {
        $f = $this->graded();
        $v = $this->published($f);
        $this->assertSame('45.0000', $v['raw_score']);
        $this->assertSame('50.0000', $v['total_possible']);
        $this->assertSame('90.00', $v['percentage']);
        $this->assertSame('27.00', $v['weighted_score']);
        $this->assertNull($v['grade_label']);
        $this->assertDatabaseCount('result_version_grades', 5);
        $this->browser($this->f['student']);
        $this->getJson('/api/v1/student/results')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.raw_score', '45.0000');
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertOk()->assertJsonPath('data.weighted_score', '27.00');
    }

    public function test_independent_reviewer_cannot_be_the_calculator_or_any_selected_manual_grader(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertForbidden();
        $other = $this->f['reviewer'];
        $this->browser($other);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $this->assertDatabaseCount('result_reviews', 1);
    }

    public function test_students_never_see_unpublished_scores_scripts_keys_feedback_or_other_students_results(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $this->browser($this->f['student']);
        $this->getJson('/api/v1/student/results')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertNotFound();
        $this->getJson('/api/v1/result-versions/'.$v['id'])->assertForbidden();
        $this->getJson('/api/v1/grading/attempts/'.$f['attempt']['id'])->assertForbidden();
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/publish', ['expected_status' => 'approved'])->assertOk();
        $this->browser($this->f['student']);
        $data = $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertOk()->json('data');
        $json = json_encode($data);
        foreach (['PrivateEssayNeverInResultDTO', 'Restricted marking feedback', 'questions', 'feedback', 'grade_revision', 'correct_answer', 'reviewer_id', 'calculated_by'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
        $other = DeliveryFixture::create('E');
        $this->browser($other['student']);
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertNotFound();
    }

    public function test_corrections_do_not_rewrite_published_snapshot_and_replacement_is_atomic(): void
    {
        $f = $this->graded();
        $v = $this->published($f);
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/corrections', ['attempt_question_id' => $f['questions']['essay']['attempt_question_id'], 'expected_grade_revision' => 1, 'score' => '9', 'reason' => 'Rechecked'])->assertCreated();
        $this->getJson('/api/v1/result-versions/'.$v['id'])->assertOk()->assertJsonPath('data.raw_score', '45.0000')->assertJsonPath('data.source_grades_current', false);
        $new = $this->calculate($f, 1);
        $this->assertSame('47.0000', $new['raw_score']);
        $this->browser($this->f['student']);
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertOk()->assertJsonPath('data.version_no', 1)->assertJsonPath('data.raw_score', '45.0000');
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/result-versions/'.$new['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$new['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $this->postJson('/api/v1/result-versions/'.$new['id'].'/publish', ['expected_status' => 'approved'])->assertOk();
        $this->browser($this->f['student']);
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertOk()->assertJsonPath('data.version_no', 2)->assertJsonPath('data.raw_score', '47.0000');
        $this->assertSame(1, DB::table('result_publications')->whereNull('revoked_at')->count());
        $this->assertDatabaseHas('result_versions', ['id' => $v['id'], 'status' => 'superseded']);
    }

    public function test_stale_approved_result_cannot_publish_after_new_grade_and_expected_state_is_checked(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'approved'])->assertStatus(409);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/corrections', ['attempt_question_id' => $f['questions']['essay']['attempt_question_id'], 'expected_grade_revision' => 1, 'score' => '6', 'reason' => 'Correction'])->assertCreated();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/publish', ['expected_status' => 'approved'])->assertStatus(409);
        $this->assertDatabaseCount('result_publications', 0);
    }

    public function test_revocation_hides_the_result_and_cannot_resurrect_an_older_publication(): void
    {
        $f = $this->graded();
        $v = $this->published($f);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/revoke', ['expected_status' => 'published'])->assertUnprocessable();
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/revoke', ['expected_status' => 'published', 'reason' => 'Authorized review'])->assertOk();
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/publish', ['expected_status' => 'approved'])->assertStatus(409);
        $this->browser($this->f['student']);
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertNotFound();
        $this->getJson('/api/v1/student/results')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('result_publications', 1);
    }

    public function test_request_changes_preserves_review_and_requires_a_new_version(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'request_changes', 'comments' => 'Check marks'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $new = $this->calculate($f, 1);
        $this->assertSame(2, $new['version_no']);
        $this->assertDatabaseHas('result_reviews', ['result_version_id' => $v['id'], 'decision' => 'request_changes']);
        $this->assertDatabaseHas('result_versions', ['id' => $v['id'], 'status' => 'superseded']);
    }

    public function test_staff_scope_and_answer_script_permissions_do_not_borrow_unrelated_global_grants(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $other = DeliveryFixture::create('E');
        $head = User::factory()->create();
        $this->role($head, 'department_head', 'unit', [$other['department']]);
        $this->role($head, 'ict_support_officer', 'global');
        $this->browser($head);
        $this->getJson('/api/v1/result-versions/'.$v['id'])->assertNotFound();
        $this->getJson('/api/v1/grading/attempts/'.$f['attempt']['id'])->assertForbidden();
        $correct = User::factory()->create();
        $this->role($correct, 'department_head', 'unit', [$this->f['department']]);
        $this->browser($correct);
        $this->getJson('/api/v1/result-versions/'.$v['id'])->assertOk();
        $this->getJson('/api/v1/grading/attempts/'.$f['attempt']['id'])->assertForbidden();
    }

    public function test_repeated_calculation_is_pinned_and_stale_input_arrays_are_never_accepted(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => 0])->assertStatus(409);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => 1])->assertOk()->assertJsonPath('data.id', $v['id']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => 1, 'grade_revision_ids' => [1]])->assertUnprocessable();
        $this->assertDatabaseCount('result_versions', 1);
    }

    public function test_exact_decimal_band_selection_uses_unrounded_ratio_and_configured_weighting(): void
    {
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'SYNTHETIC', 'version_no' => 1, 'name' => 'Synthetic boundary']);
        DB::table('grading_bands')->insert([['grading_scale_id' => $scale, 'label' => 'Below', 'lower_percent' => '0', 'upper_percent' => '89.9999'], ['grading_scale_id' => $scale, 'label' => 'Above', 'lower_percent' => '89.9999', 'upper_percent' => '100']]);
        DB::table('examination_revisions')->where('id', $this->f['revision'])->update(['grading_scale_id' => $scale]);
        $f = $this->graded();
        $v = $this->calculate($f);
        $this->assertSame('Above', $v['grade_label']);
        $this->assertSame('27.00', $v['weighted_score']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/corrections', ['attempt_question_id' => $f['questions']['essay']['attempt_question_id'], 'expected_grade_revision' => 1, 'score' => '6.9999', 'reason' => 'Decimal boundary'])->assertCreated();
        $new = $this->calculate($f, 1);
        $this->assertSame('90.00', $new['percentage']);
        $this->assertSame('Below', $new['grade_label']);
    }

    public function test_matching_per_pair_is_supported_without_short_answer_ai_grading(): void
    {
        $matchingVersion = $this->f['questions'][2]['version_id'];
        DB::table('question_matching_settings')->where('question_version_id', $matchingVersion)->update(['grading_method' => 'per_pair']);
        $f = $this->closed();
        $this->assertDatabaseCount('grade_revisions', 3);
        $this->assertDatabaseHas('grade_revisions', ['score' => '5.0000', 'method' => 'automatic']);
        $this->assertSame(0, DB::table('grade_revisions')->join('responses', 'responses.id', '=', 'grade_revisions.response_id')->whereIn('attempt_question_id', [$f['questions']['short_answer']['attempt_question_id'], $f['questions']['essay']['attempt_question_id']])->count());
    }

    public function test_legacy_backfill_command_is_bounded_repeatable_and_does_not_overwrite_existing_grades(): void
    {
        $f = $this->closed();
        DB::table('grade_revisions')->delete();
        $this->artisan('exam:grade-objective-attempts', ['--limit' => 10])->expectsOutputToContain('created grades 2')->assertSuccessful();
        $this->artisan('exam:grade-objective-attempts', ['--limit' => 10])->expectsOutputToContain('created grades 0')->assertSuccessful();
        $this->artisan('exam:grade-objective-attempts', ['--limit' => 0])->assertExitCode(2);
        $this->assertDatabaseCount('grade_revisions', 2);
    }

    public function test_result_calculation_audit_failure_rolls_back_all_result_rows(): void
    {
        $f = $this->graded();
        DB::listen(function ($e) {
            if (str_starts_with($e->sql, 'insert into `audit_logs`')) {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => 0])->assertStatus(500);
        $this->assertDatabaseCount('results', 0);
        $this->assertDatabaseCount('result_versions', 0);
        $this->assertDatabaseCount('result_version_grades', 0);
    }

    public function test_reseeding_preserves_a_deliberate_publication_grant_revocation(): void
    {
        $role = Role::query()->where('code', 'system_administrator')->firstOrFail();
        $role->permissions()->detach(DB::table('permissions')->where('code', 'results.publish')->value('id'));
        $this->seed(BatchFivePermissionsSeeder::class);
        $this->assertFalse($role->permissions()->where('code', 'results.publish')->exists());
        $this->assertDatabaseCount('roles', 8);
        $this->assertDatabaseCount('question_types', 5);
    }

    public function test_selected_manual_grader_is_not_independent_even_when_someone_else_calculated(): void
    {
        $f = $this->graded();
        $officer = User::factory()->create();
        $this->role($officer, 'examination_officer', 'unit', [$this->f['department']]);
        $this->browser($officer);
        $v = $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/result-versions', ['expected_version_no' => 0])->assertOk()->json('data');
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/result-versions/'.$v['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertForbidden();
        $this->assertDatabaseCount('result_reviews', 0);
    }

    public function test_exact_pairs_and_repeating_fraction_scores_use_the_configured_rules(): void
    {
        $version = $this->f['questions'][2]['version_id'];
        DB::table('question_matching_settings')->where('question_version_id', $version)->update(['grading_method' => 'exact_pairs']);
        $f = $this->closed();
        $response = DB::table('responses')->where('attempt_question_id', $f['questions']['matching']['attempt_question_id'])->value('id');
        $this->assertDatabaseHas('grade_revisions', ['response_id' => $response, 'score' => '0.0000']);
        $other = DeliveryFixture::create('E');
        $version = $other['questions'][2]['version_id'];
        DB::table('question_matching_settings')->where('question_version_id', $version)->update(['grading_method' => 'per_pair']);
        $left = DB::table('matching_left_items')->insertGetId(['question_version_id' => $version, 'position' => 3, 'body' => 'L3']);
        $right = DB::table('matching_right_items')->insertGetId(['question_version_id' => $version, 'position' => 3, 'body' => 'R3']);
        DB::table('matching_keys')->insert(['left_item_id' => $left, 'right_item_id' => $right]);
        $this->browser($other['student']);
        $a = $this->postJson('/api/v1/student/examinations/'.$other['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt');
        $q = $this->questions($a)['matching'];
        $this->putJson('/api/v1/student/attempts/'.$a['id'].'/answers', ['answers' => [['attempt_question_id' => $q['attempt_question_id'], 'expected_save_revision' => 0, 'answer' => [['left_item_id' => $q['left'][0]['id'], 'right_item_id' => $q['right'][1]['id']]]]]])->assertOk();
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertOk();
        $r = DB::table('responses')->where('attempt_question_id', $q['attempt_question_id'])->value('id');
        $this->assertDatabaseHas('grade_revisions', ['response_id' => $r, 'score' => '3.3333']);
    }

    public function test_mcq_multiple_choice_uses_exact_sets_not_partial_credit(): void
    {
        $version = $this->f['questions'][0]['version_id'];
        DB::table('question_choice_settings')->where('question_version_id', $version)->update(['allow_multiple' => true]);
        $second = DB::table('question_options')->where('question_version_id', $version)->where('position', 2)->value('id');
        DB::table('question_choice_keys')->insert(['question_option_id' => $second]);
        $f = $this->closed();
        $r = DB::table('responses')->where('attempt_question_id', $f['questions']['mcq']['attempt_question_id'])->value('id');
        $this->assertDatabaseHas('grade_revisions', ['response_id' => $r, 'score' => '0.0000']);
    }

    public function test_failed_replacement_publication_preserves_the_old_visible_result_atomically(): void
    {
        $f = $this->graded();
        $old = $this->published($f);
        $this->browser($this->f['instructor']);
        $this->postJson('/api/v1/grading/attempts/'.$f['attempt']['id'].'/corrections', ['attempt_question_id' => $f['questions']['essay']['attempt_question_id'], 'expected_grade_revision' => 1, 'score' => '9', 'reason' => 'Review'])->assertCreated();
        $new = $this->calculate($f, 1);
        $this->postJson('/api/v1/result-versions/'.$new['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$new['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        DB::listen(function ($e) {
            if (str_starts_with($e->sql, 'insert into `audit_logs`')) {
                throw new \RuntimeException('Synthetic publication audit failure');
            }
        });
        $this->postJson('/api/v1/result-versions/'.$new['id'].'/publish', ['expected_status' => 'approved'])->assertStatus(500);
        $this->assertDatabaseCount('result_publications', 1);
        $this->assertDatabaseHas('result_versions', ['id' => $old['id'], 'status' => 'published']);
        $this->assertDatabaseHas('result_versions', ['id' => $new['id'], 'status' => 'approved']);
        $this->assertNull(DB::table('result_publications')->where('result_version_id', $old['id'])->value('revoked_at'));
    }

    public function test_foreign_grade_inputs_are_rejected_instead_of_being_added_to_a_result(): void
    {
        $f = $this->graded();
        $v = $this->calculate($f);
        $other = DeliveryFixture::create('E');
        $this->browser($other['student']);
        $a = $this->postJson('/api/v1/student/examinations/'.$other['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt');
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertOk();
        $grade = DB::table('grade_revisions')->join('responses', 'responses.id', '=', 'grade_revisions.response_id')->join('attempt_questions', 'attempt_questions.id', '=', 'responses.attempt_question_id')->where('examination_attempt_id', $a['id'])->value('grade_revisions.id');
        DB::table('result_version_grades')->insert(['result_version_id' => $v['id'], 'grade_revision_id' => $grade]);
        $this->browser($this->f['reviewer']);
        $this->getJson('/api/v1/result-versions/'.$v['id'])->assertStatus(409);
    }

    public function test_earned_published_results_remain_owned_after_course_completion_and_revocation_is_immediate(): void
    {
        $f = $this->graded();
        $v = $this->published($f);
        DB::table('course_enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'completed']);
        $this->browser($this->f['student']);
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertOk();
        $role = Role::query()->where('code', 'student')->firstOrFail();
        $role->permissions()->detach(DB::table('permissions')->where('code', 'student_results.view')->value('id'));
        $this->getJson('/api/v1/student/results/'.$v['result_id'])->assertForbidden();
    }
}
