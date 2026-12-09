<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use Carbon\Carbon;
use Database\Seeders\BatchFourPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

class BatchFourDeliveryTest extends BatchTwoTestCase
{
    private array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $this->f = DeliveryFixture::create();
        $this->browser($this->f['student']);
    }

    private function start(int $count = 0): array
    {
        return $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => $count])->assertOk()->json('data.attempt');
    }

    private function paper(array $a): array
    {
        return $this->getJson('/api/v1/student/attempts/'.$a['id'])->assertOk()->json('data');
    }

    private function byType(array $a): array
    {
        $out = [];
        foreach ($a['questions'] as $q) {
            $out[$q['type']] = $q;
        }

        return $out;
    }

    private function save(array $a, array $answers)
    {
        return $this->putJson('/api/v1/student/attempts/'.$a['id'].'/answers', ['answers' => $answers]);
    }

    private function answer(array $q, mixed $answer, int $revision = 0): array
    {
        return ['attempt_question_id' => $q['attempt_question_id'], 'expected_save_revision' => $revision, 'answer' => $answer];
    }

    public function test_own_schedule_is_metadata_only_and_other_roles_cannot_impersonate_students(): void
    {
        $this->getJson('/api/v1/student/examinations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.attempt_count', 0)->assertJsonMissingPath('data.0.instructions')->assertJsonMissingPath('data.0.questions');
        $this->browser($this->f['reviewer']);
        $this->getJson('/api/v1/student/examinations')->assertForbidden();
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertForbidden();
    }

    public function test_start_resume_and_fixed_snapshot_do_not_allocate_duplicate_attempts(): void
    {
        $a = $this->start();
        $again = $this->start();
        $this->assertSame($a['id'], $again['id']);
        $this->assertSame($a['deadline_at'], $again['deadline_at']);
        $first = $this->paper($a);
        $second = $this->paper($a);
        $this->assertSame(array_column($first['questions'], 'attempt_question_id'), array_column($second['questions'], 'attempt_question_id'));
        $this->assertDatabaseCount('examination_attempts', 1);
        $this->assertDatabaseCount('attempt_questions', 5);
        $this->assertSame('2026-03-01T11:00:00.000000Z', $a['deadline_at']);
        $this->assertSame(3600, $first['remaining_seconds']);
    }

    public function test_live_student_dto_never_contains_any_answer_key_or_bank_metadata(): void
    {
        $a = $this->paper($this->start());
        $json = json_encode($a);
        foreach (['NeverDeliverRestrictedExplanation', 'correct_answer', 'is_correct', 'grading_method', 'explanation', 'question_version_id', 'author_id', 'grading_scale_id'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
        $this->assertCount(5, $a['questions']);
        $this->getJson('/api/v1/questions')->assertForbidden();
        $this->getJson('/api/v1/examination-revisions/'.$this->f['revision'].'/paper')->assertForbidden();
    }

    public function test_all_five_answer_types_are_normalized_and_resume_round_trips_false(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a));
        $answers = [$this->answer($q['mcq'], [$q['mcq']['options'][0]['id']]), $this->answer($q['true_false'], false), $this->answer($q['matching'], [['left_item_id' => $q['matching']['left'][0]['id'], 'right_item_id' => $q['matching']['right'][1]['id']]]), $this->answer($q['short_answer'], 'Short fixture answer'), $this->answer($q['essay'], 'Essay fixture answer')];
        $this->save($a, $answers)->assertOk()->assertJsonPath('data.accepted', true)->assertJsonCount(5, 'data.saved');
        $this->assertDatabaseCount('responses', 5);
        $this->assertDatabaseCount('response_choices', 1);
        $this->assertDatabaseCount('response_booleans', 1);
        $this->assertDatabaseCount('response_matches', 1);
        $this->assertDatabaseCount('response_texts', 2);
        $round = $this->byType($this->paper($a));
        $this->assertFalse($round['true_false']['answer']);
        $this->assertSame('Essay fixture answer', $round['essay']['answer']);
        $this->assertSame(1, $round['mcq']['save_revision']);
        $this->assertStringNotContainsString('Essay fixture answer', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_retry_is_idempotent_and_conflicting_stale_writes_are_rejected(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a))['essay'];
        $body = [$this->answer($q, 'First')];
        $this->save($a, $body)->assertOk()->assertJsonPath('data.saved.0.save_revision', 1);
        $this->save($a, $body)->assertOk()->assertJsonPath('data.saved.0.save_revision', 1)->assertJsonPath('data.saved.0.replayed', true);
        $this->save($a, [$this->answer($q, 'Other', 0)])->assertStatus(409);
        $this->save($a, [$this->answer($q, 'Newer', 1)])->assertOk()->assertJsonPath('data.saved.0.save_revision', 2);
        $this->save($a, $body)->assertStatus(409);
        $this->assertSame('Newer', $this->byType($this->paper($a))['essay']['answer']);
    }

    public function test_invalid_later_answer_rolls_back_the_entire_save_batch(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a));
        $this->save($a, [$this->answer($q['essay'], 'Would save'), $this->answer($q['mcq'], [9999999])])->assertUnprocessable();
        $this->assertDatabaseCount('responses', 0);
    }

    public function test_answer_clear_uses_empty_child_relations_without_inventing_an_answer(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a));
        $this->save($a, [$this->answer($q['true_false'], false), $this->answer($q['essay'], 'Text')])->assertOk();
        $this->save($a, [$this->answer($q['true_false'], null, 1), $this->answer($q['essay'], null, 1)])->assertOk();
        $this->assertDatabaseCount('responses', 2);
        $this->assertDatabaseCount('response_booleans', 0);
        $this->assertDatabaseCount('response_texts', 0);
        $q = $this->byType($this->paper($a));
        $this->assertNull($q['true_false']['answer']);
        $this->assertSame(2, $q['essay']['save_revision']);
    }

    public function test_cross_student_and_cross_question_ids_cannot_change_an_answer(): void
    {
        $a = $this->start();
        $other = DeliveryFixture::create('E');
        $this->browser($other['student']);
        $this->getJson('/api/v1/student/attempts/'.$a['id'])->assertNotFound();
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertNotFound();
        $b = $this->postJson('/api/v1/student/examinations/'.$other['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt');
        $otherPaper = $this->byType($this->paper($b));
        $this->browser($this->f['student']);
        $q = $this->byType($this->paper($a));
        $this->save($a, [$this->answer($otherPaper['essay'], 'Attack')])->assertNotFound();
        $this->save($a, [$this->answer($q['mcq'], [$otherPaper['mcq']['options'][0]['id']])])->assertUnprocessable();
        $this->assertDatabaseCount('responses', 0);
    }

    public function test_boundary_time_auto_submits_and_never_persists_a_late_answer(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a))['essay'];
        $this->travelTo(Carbon::parse('2026-03-01 11:00:00', 'UTC'));
        $this->save($a, [$this->answer($q, 'Too late')])->assertOk()->assertJsonPath('data.accepted', false)->assertJsonPath('data.attempt.status', 'auto_submitted');
        $this->assertDatabaseCount('response_texts', 0);
        $this->assertDatabaseCount('grade_revisions', 2);
        $this->getJson('/api/v1/student/attempts/'.$a['id'])->assertOk()->assertJsonMissingPath('data.questions')->assertJsonPath('data.submitted_at', '2026-03-01T11:00:00.000000Z');
    }

    public function test_submit_is_idempotent_and_terminal_attempt_cannot_accept_saves(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a))['essay'];
        $this->save($a, [$this->answer($q, 'Final saved answer')])->assertOk();
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertOk()->assertJsonPath('data.attempt.status', 'submitted')->assertJsonPath('data.already_submitted', false);
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertOk()->assertJsonPath('data.already_submitted', true);
        $this->save($a, [$this->answer($q, 'Tamper', 1)])->assertStatus(409);
        $this->assertDatabaseCount('response_texts', 1);
        $this->getJson('/api/v1/student/attempts/'.$a['id'])->assertOk()->assertJsonMissingPath('data.questions');
    }

    public function test_attempt_count_precondition_prevents_a_retry_allocating_a_retake(): void
    {
        $a = $this->start();
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertOk();
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertStatus(409);
        $b = $this->start(1);
        $this->assertSame(2, $b['attempt_no']);
        $this->postJson('/api/v1/student/attempts/'.$b['id'].'/submit')->assertOk();
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 2])->assertStatus(409);
        $this->assertDatabaseCount('examination_attempts', 2);
    }

    public function test_window_eligibility_and_current_academic_context_are_rechecked(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 09:59:59', 'UTC'));
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertStatus(409);
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        DB::table('course_enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'withdrawn']);
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertForbidden();
        DB::table('course_enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'active']);
        $a = $this->start();
        DB::table('student_program_enrollments')->where('id', $this->f['admission'])->update(['status' => 'withdrawn']);
        $this->getJson('/api/v1/student/attempts/'.$a['id'])->assertForbidden();
    }

    public function test_late_start_deadline_is_capped_by_availability_end(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 11:45:00', 'UTC'));
        $a = $this->start();
        $this->assertSame('2026-03-01T12:00:00.000000Z', $a['deadline_at']);
        $this->assertSame(900, $a['remaining_seconds']);
    }

    public function test_expiry_command_works_without_a_browser_and_is_repeatable(): void
    {
        $a = $this->start();
        $this->travelTo(Carbon::parse('2026-03-01 11:01:00', 'UTC'));
        $this->artisan('exam:expire-attempts')->expectsOutputToContain('auto-submitted 1')->assertSuccessful();
        $this->artisan('exam:expire-attempts')->expectsOutputToContain('auto-submitted 0')->assertSuccessful();
        $this->artisan('exam:expire-attempts', ['--limit' => 0])->assertExitCode(2);
        $this->assertDatabaseHas('examination_attempts', ['id' => $a['id'], 'status' => 'auto_submitted']);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'attempts.auto_submitted')->count());
    }

    public function test_monitor_scope_has_no_answers_and_void_requires_a_reason(): void
    {
        $a = $this->start();
        $this->browser($this->f['instructor']);
        $this->getJson('/api/v1/examinations/'.$this->f['examination'].'/attempts')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.questions');
        $this->postJson('/api/v1/attempts/'.$a['id'].'/void', ['reason' => 'No right'])->assertForbidden();
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/attempts/'.$a['id'].'/void', [])->assertUnprocessable();
        $this->postJson('/api/v1/attempts/'.$a['id'].'/void', ['reason' => 'Synthetic incident'])->assertOk()->assertJsonPath('data.attempt.status', 'voided');
        $this->browser($this->f['student']);
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit')->assertStatus(409);
        $b = $this->start(1);
        $this->assertSame(2, $b['attempt_no']);
    }

    public function test_deadline_audit_failure_rolls_back_closure_and_returns_failure(): void
    {
        $a = $this->start();
        $this->travelTo(Carbon::parse('2026-03-01 11:01:00', 'UTC'));
        DB::listen(function ($e) {
            if (str_starts_with($e->sql, 'insert into `audit_logs`')) {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->getJson('/api/v1/student/attempts/'.$a['id'])->assertStatus(500);
        $this->assertDatabaseHas('examination_attempts', ['id' => $a['id'], 'status' => 'in_progress']);
    }

    public function test_no_client_timing_author_or_status_fields_are_accepted(): void
    {
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0, 'deadline_at' => '2099-01-01'])->assertUnprocessable();
        $a = $this->start();
        $this->postJson('/api/v1/student/attempts/'.$a['id'].'/submit', ['status' => 'submitted'])->assertUnprocessable();
        $this->assertDatabaseHas('examination_attempts', ['id' => $a['id'], 'status' => 'in_progress']);
    }

    public function test_single_choice_boolean_and_matching_answer_validation_are_strict(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a));
        $this->save($a, [$this->answer($q['mcq'], array_column($q['mcq']['options'], 'id'))])->assertUnprocessable();
        $this->save($a, [$this->answer($q['true_false'], 'false')])->assertUnprocessable();
        $pairs = [['left_item_id' => $q['matching']['left'][0]['id'], 'right_item_id' => $q['matching']['right'][0]['id']], ['left_item_id' => $q['matching']['left'][1]['id'], 'right_item_id' => $q['matching']['right'][0]['id']]];
        $this->save($a, [$this->answer($q['matching'], $pairs)])->assertUnprocessable();
        $this->assertDatabaseCount('responses', 0);
    }

    public function test_reseeding_does_not_restore_revoked_delivery_permission(): void
    {
        $role = Role::query()->where('code', 'student')->firstOrFail();
        $role->permissions()->detach(DB::table('permissions')->where('code', 'delivery.start')->value('id'));
        $this->seed(BatchFourPermissionsSeeder::class);
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertForbidden();
        $this->getJson('/api/v1/student/examinations')->assertOk();
    }

    public function test_new_attempt_blocks_older_batch_unpublish_and_eligibility_edit(): void
    {
        $this->start();
        $this->browser($this->f['reviewer']);
        $v = $this->getJson('/api/v1/examination-revisions/'.$this->f['revision'])->assertOk()->json('data');
        $this->postJson('/api/v1/examination-revisions/'.$this->f['revision'].'/unpublish', ['expected_updated_at' => $v['updated_at']])->assertStatus(409);
        $this->putJson('/api/v1/examinations/'.$this->f['examination'].'/eligibilities', ['course_enrollment_id' => $this->f['enrollment'], 'status' => 'ineligible', 'reason' => 'Must not rewrite'])->assertStatus(409);
    }

    public function test_answer_whitespace_is_preserved_and_legacy_grades_freeze_response_inputs(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a))['essay'];
        $text = "  Exact text\n    indentation  ";
        $this->save($a, [$this->answer($q, $text)])->assertOk();
        $this->assertSame($text, $this->byType($this->paper($a))['essay']['answer']);
        $response = DB::table('responses')->where('attempt_question_id', $q['attempt_question_id'])->value('id');
        DB::table('grade_revisions')->insert(['response_id' => $response, 'revision_no' => 1, 'score' => '1.0000', 'method' => 'manual', 'graded_by' => $this->f['instructor']->id, 'graded_at' => now()]);
        $this->save($a, [$this->answer($q, 'Changed', 1)])->assertStatus(409);
        $this->browser($this->f['reviewer']);
        $this->postJson('/api/v1/attempts/'.$a['id'].'/void', ['reason' => 'Cannot void graded legacy state'])->assertStatus(409);
        $this->assertDatabaseHas('response_texts', ['response_id' => $response, 'answer' => $text]);
    }

    public function test_a_deadline_crossed_during_answer_validation_commits_only_expiry(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a))['mcq'];
        $this->travelTo(Carbon::parse('2026-03-01 10:59:59', 'UTC'));
        DB::listen(function ($e) {
            if (str_contains($e->sql, 'question_options')) {
                $this->travelTo(Carbon::parse('2026-03-01 11:00:00', 'UTC'));
            }
        });
        $this->save($a, [$this->answer($q, [$q['options'][0]['id']])])->assertOk()->assertJsonPath('data.accepted', false)->assertJsonPath('data.attempt.status', 'auto_submitted');
        $this->assertDatabaseCount('response_texts', 0);
        $this->assertDatabaseCount('grade_revisions', 2);
    }

    public function test_a_revoked_capability_cannot_borrow_a_global_role_scope(): void
    {
        $this->role($this->f['student'], 'ict_support_officer', 'global');
        $role = Role::query()->where('code', 'student')->firstOrFail();
        $role->permissions()->detach(DB::table('permissions')->where('code', 'delivery.start')->value('id'));
        $this->postJson('/api/v1/student/examinations/'.$this->f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertForbidden();
    }

    public function test_save_audit_failure_rolls_back_normalized_answer_changes(): void
    {
        $a = $this->start();
        $q = $this->byType($this->paper($a))['essay'];
        DB::listen(function ($e) {
            if (str_starts_with($e->sql, 'insert into `audit_logs`')) {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->save($a, [$this->answer($q, 'Cannot commit')])->assertStatus(500);
        $this->assertDatabaseCount('responses', 0);
        $this->assertDatabaseCount('response_texts', 0);
    }
}
