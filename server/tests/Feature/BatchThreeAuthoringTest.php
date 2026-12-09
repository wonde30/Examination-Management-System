<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\BatchThreePermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\ExaminationFixture;

class BatchThreeAuthoringTest extends BatchTwoTestCase
{
    private array $f;

    private User $teacher;

    private int $category;

    private int $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 08:00:00', 'UTC'));
        $this->f = AcademicFixture::create();
        $this->teacher = $this->f['instructor'];
        $this->role($this->teacher, 'instructor', 'assigned');
        $this->type = DB::table('examination_types')->insertGetId(['code' => 'FIXTURE', 'name' => 'Synthetic fixture type']);
        $this->category = DB::table('question_categories')->insertGetId(['course_id' => $this->f['course'], 'name' => 'Fixture category']);
        $this->browser($this->teacher);
    }

    private function payload(string $type = 'mcq'): array
    {
        $d = ['question_category_id' => $this->category, 'type' => $type, 'prompt' => 'Fixture prompt', 'explanation' => 'Restricted fixture explanation'];

        return $d + match ($type) {
            'mcq' => ['options' => [['body' => 'First', 'is_correct' => true], ['body' => 'Second', 'is_correct' => false]]],'true_false' => ['correct_answer' => false],'matching' => ['left' => ['Left one', 'Left two'], 'right' => ['Right one', 'Right two'], 'pairs' => [['left' => 1, 'right' => 2], ['left' => 2, 'right' => 1]], 'grading_method' => 'exact_pairs'],default => []
        };
    }

    private function examData(): array
    {
        return ['course_offering_id' => $this->f['offering'], 'code' => 'FIXTURE-EXAM', 'title' => 'Synthetic paper', 'instructions' => 'Fixture instructions', 'examination_type_id' => $this->type, 'starts_at' => '2026-03-02T10:00:00Z', 'ends_at' => '2026-03-02T12:00:00Z', 'duration_seconds' => 3600, 'attempt_limit' => 1, 'question_order' => 'fixed', 'weight_percent' => '30.0000', 'rounding_places' => 2];
    }

    private function draft(): array
    {
        $q = $this->postJson('/api/v1/questions', $this->payload())->assertCreated()->json('data');
        $v = $this->postJson('/api/v1/examinations', $this->examData())->assertCreated()->json('data.revision');

        return $this->putJson('/api/v1/examination-revisions/'.$v['id'].'/paper', ['expected_updated_at' => $v['updated_at'], 'questions' => [['question_version_id' => $q['version_id'], 'max_mark' => '10.0000']]])->assertOk()->json('data');
    }

    private function approve(array $v): array
    {
        $v = $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/submit', ['expected_updated_at' => $v['updated_at']])->assertOk()->json('data');
        $reviewer = User::factory()->create();
        $this->role($reviewer, 'department_head', 'unit', [$this->f['department']]);
        $this->browser($reviewer);

        return $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/review', ['expected_updated_at' => $v['updated_at'], 'decision' => 'approve'])->assertOk()->json('data');
    }

    public function test_all_five_types_use_normalized_keys_and_regular_reads_never_expose_them(): void
    {
        $this->getJson('/api/v1/question-types')->assertOk()->assertJsonCount(5, 'data');
        foreach (['mcq', 'true_false', 'matching', 'short_answer', 'essay'] as $type) {
            $q = $this->postJson('/api/v1/questions', $this->payload($type))->assertCreated()->json('data');
            $url = '/api/v1/questions/'.$q['question_id'].'/versions/'.$q['version_id'];
            $read = $this->getJson($url)->assertOk()->assertJsonPath('data.type', $type)->assertJsonMissingPath('data.explanation')->assertJsonMissingPath('data.correct_answer')->assertJsonMissingPath('data.pairs')->assertJsonMissingPath('data.options.0.is_correct');
            $keys = $this->getJson($url.'/keys')->assertOk()->assertJsonPath('data.explanation', 'Restricted fixture explanation');
            if ($type === 'mcq') {
                $keys->assertJsonPath('data.options.0.is_correct', true);
            }
            if ($type === 'true_false') {
                $keys->assertJsonPath('data.correct_answer', false);
            }
            if ($type === 'matching') {
                $keys->assertJsonCount(2, 'data.pairs');
            }
        }
        $this->assertDatabaseCount('questions', 5);
        $this->assertDatabaseCount('question_versions', 5);
        $this->assertDatabaseCount('question_choice_keys', 1);
        $this->assertDatabaseCount('matching_keys', 2);
    }

    public function test_question_append_is_immutable_and_stale_edits_are_rejected(): void
    {
        $q = $this->postJson('/api/v1/questions', $this->payload())->assertCreated()->json('data');
        $d = $this->payload('essay');
        unset($d['question_category_id']);
        $d['expected_version_no'] = 1;
        $d['prompt'] = 'New text';
        $this->postJson('/api/v1/questions/'.$q['question_id'].'/versions', $d)->assertCreated()->assertJsonPath('data.version_no', 2);
        $this->postJson('/api/v1/questions/'.$q['question_id'].'/versions', $d)->assertStatus(409);
        $this->getJson('/api/v1/questions/'.$q['question_id'].'/versions/'.$q['version_id'])->assertOk()->assertJsonPath('data.prompt', 'Fixture prompt');
        $this->postJson('/api/v1/questions/'.$q['question_id'].'/archive')->assertOk();
        $d['expected_version_no'] = 2;
        $this->postJson('/api/v1/questions/'.$q['question_id'].'/versions', $d)->assertStatus(409);
    }

    public function test_invalid_keys_and_cross_type_fields_do_not_leave_partial_questions(): void
    {
        $d = $this->payload();
        $d['options'][1]['is_correct'] = true;
        $this->postJson('/api/v1/questions', $d)->assertUnprocessable();
        $d = $this->payload('true_false');
        unset($d['correct_answer']);
        $this->postJson('/api/v1/questions', $d)->assertUnprocessable();
        $d = $this->payload('essay');
        $d['correct_answer'] = true;
        $this->postJson('/api/v1/questions', $d)->assertUnprocessable();
        $d = $this->payload('matching');
        $d['pairs'][1]['left'] = 1;
        $this->postJson('/api/v1/questions', $d)->assertUnprocessable();
        $d = $this->payload('matching');
        $d['pairs'][1]['right'] = 2;
        $this->postJson('/api/v1/questions', $d)->assertUnprocessable();
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('question_versions', 0);
    }

    public function test_scope_and_capability_must_match_and_ownership_prevents_peer_editing(): void
    {
        $other = AcademicFixture::create('B');
        $this->getJson('/api/v1/questions')->assertOk()->assertJsonCount(0, 'data');
        $d = $this->payload();
        $d['question_category_id'] = DB::table('question_categories')->insertGetId(['course_id' => $other['course'], 'name' => 'Other category']);
        $this->postJson('/api/v1/questions', $d)->assertNotFound();
        $q = $this->postJson('/api/v1/questions', $this->payload())->assertCreated()->json('data');
        $peer = User::factory()->create();
        DB::table('instructor_profiles')->insert(['user_id' => $peer->id, 'employee_number' => 'PEER']);
        DB::table('instructor_assignments')->insert(['course_offering_id' => $this->f['offering'], 'instructor_id' => $peer->id]);
        $this->role($peer, 'instructor', 'assigned');
        $this->browser($peer);
        $this->getJson('/api/v1/questions/'.$q['question_id'])->assertOk();
        $this->postJson('/api/v1/questions/'.$q['question_id'].'/archive')->assertForbidden();
        $this->role($peer, 'ict_support_officer', 'global');
        $this->getJson('/api/v1/question-categories')->assertOk()->assertJsonCount(1, 'data');
        $student = $this->f['student'];
        $this->role($student, 'student', 'self');
        $this->browser($student);
        $this->getJson('/api/v1/questions')->assertForbidden();
        $this->getJson('/api/v1/examinations')->assertForbidden();
    }

    public function test_category_cycles_cross_course_parents_and_duplicates_are_rejected(): void
    {
        $child = $this->postJson('/api/v1/question-categories', ['course_id' => $this->f['course'], 'name' => 'Child', 'parent_id' => $this->category])->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/question-categories/'.$this->category, ['name' => 'Parent', 'parent_id' => $child])->assertUnprocessable();
        $this->postJson('/api/v1/question-categories', ['course_id' => $this->f['course'], 'name' => 'Child'])->assertStatus(409);
    }

    public function test_full_independent_review_schedule_publish_unpublish_and_cancel_sequence(): void
    {
        $v = $this->approve($this->draft());
        $id = $v['id'];
        $this->browser($this->admin());
        foreach (['schedule' => 'scheduled', 'publish' => 'published', 'unpublish' => 'unpublished', 'cancel' => 'cancelled'] as $action => $status) {
            $v = $this->postJson('/api/v1/examination-revisions/'.$id.'/'.$action, ['expected_updated_at' => $v['updated_at']])->assertOk()->assertJsonPath('data.status', $status)->json('data');
        }
        $this->assertDatabaseHas('examination_reviews', ['examination_revision_id' => $id, 'decision' => 'approve']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'examinations.publish', 'subject_key' => (string) $id]);
        $this->assertDatabaseHas('audit_log_units', ['academic_unit_id' => $this->f['department']]);
    }

    public function test_unapproved_or_empty_paper_cannot_be_released_and_dates_are_validated(): void
    {
        $d = $this->examData();
        $d['duration_seconds'] = 10000;
        $this->postJson('/api/v1/examinations', $d)->assertUnprocessable();
        $d = $this->examData();
        $d['ends_at'] = '2027-03-01T12:00:00Z';
        $this->postJson('/api/v1/examinations', $d)->assertUnprocessable();
        $v = $this->postJson('/api/v1/examinations', $this->examData())->assertCreated()->json('data.revision');
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/submit', ['expected_updated_at' => $v['updated_at']])->assertUnprocessable();
        $this->browser($this->admin());
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/publish', ['expected_updated_at' => $v['updated_at']])->assertStatus(409);
    }

    public function test_reviewed_papers_are_immutable_and_rejection_requires_new_revision(): void
    {
        $v = $this->draft();
        $this->capability('instructor', 'examinations.review');
        $v = $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/submit', ['expected_updated_at' => $v['updated_at']])->assertOk()->json('data');
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/review', ['expected_updated_at' => $v['updated_at'], 'decision' => 'approve'])->assertForbidden();
        $this->patchJson('/api/v1/examination-revisions/'.$v['id'], ['expected_updated_at' => $v['updated_at'], 'title' => 'Tamper'])->assertStatus(409);
        $reviewer = User::factory()->create();
        $this->role($reviewer, 'department_head', 'unit', [$this->f['department']]);
        $this->browser($reviewer);
        $v = $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/review', ['expected_updated_at' => $v['updated_at'], 'decision' => 'request_changes', 'comments' => 'Revise wording'])->assertOk()->json('data');
        $this->browser($this->teacher);
        $clone = $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/clone', ['expected_updated_at' => $v['updated_at']])->assertCreated()->assertJsonPath('data.revision_no', 2)->assertJsonPath('data.status', 'draft')->json('data');
        $this->assertNotSame($v['questions'][0]['id'], $clone['questions'][0]['id']);
        $this->assertSame($v['questions'][0]['question_version_id'], $clone['questions'][0]['question_version_id']);
        $this->assertDatabaseHas('examination_reviews', ['examination_revision_id' => $v['id'], 'decision' => 'request_changes']);
    }

    public function test_draft_optimistic_concurrency_and_pinned_question_versions(): void
    {
        $v = $this->draft();
        $old = $v['updated_at'];
        $id = $v['id'];
        $new = $this->patchJson('/api/v1/examination-revisions/'.$id, ['expected_updated_at' => $old, 'title' => 'Changed'])->assertOk()->json('data');
        $this->assertNotSame($old, $new['updated_at']);
        $this->patchJson('/api/v1/examination-revisions/'.$id, ['expected_updated_at' => $old, 'title' => 'Lost edit'])->assertStatus(409);
        $q = DB::table('question_versions')->where('id', $v['questions'][0]['question_version_id'])->first();
        $d = $this->payload('essay');
        unset($d['question_category_id']);
        $d['expected_version_no'] = 1;
        $this->postJson('/api/v1/questions/'.$q->question_id.'/versions', $d)->assertCreated();
        $this->getJson('/api/v1/examination-revisions/'.$id.'/paper')->assertOk()->assertJsonPath('data.questions.0.content.type', 'mcq')->assertJsonMissingPath('data.questions.0.content.options.0.is_correct');
    }

    public function test_eligibility_checks_enrollment_membership_and_scope(): void
    {
        $v = $this->draft();
        $id = $v['examination_id'];
        $this->putJson('/api/v1/examinations/'.$id.'/eligibilities', ['course_enrollment_id' => $this->f['enrollment'], 'status' => 'eligible'])->assertOk();
        $this->getJson('/api/v1/examinations/'.$id.'/eligibilities')->assertOk()->assertJsonCount(1, 'data');
        DB::table('course_enrollments')->where('id', $this->f['enrollment'])->update(['status' => 'withdrawn']);
        $this->putJson('/api/v1/examinations/'.$id.'/eligibilities', ['course_enrollment_id' => $this->f['enrollment'], 'status' => 'eligible'])->assertUnprocessable();
        $this->putJson('/api/v1/examinations/'.$id.'/eligibilities', ['course_enrollment_id' => $this->f['enrollment'], 'status' => 'ineligible', 'reason' => 'Fixture withdrawal'])->assertOk();
        $other = AcademicFixture::create('B');
        $this->putJson('/api/v1/examinations/'.$id.'/eligibilities', ['course_enrollment_id' => $other['enrollment'], 'status' => 'eligible'])->assertUnprocessable();
    }

    public function test_configuration_is_global_write_and_scales_are_immutable_versions(): void
    {
        $this->postJson('/api/v1/examination-types', ['code' => 'DENIED', 'name' => 'Denied'])->assertForbidden();
        $this->browser($this->admin());
        $id = $this->postJson('/api/v1/examination-types', ['code' => 'FINAL', 'name' => 'Fixture final'])->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/examination-types/'.$id, ['name' => 'Fixture inactive', 'is_active' => false])->assertOk();
        $d = ['code' => 'FIXTURE-SCALE', 'name' => 'Synthetic thresholds only', 'bands' => [['label' => 'Low', 'lower_percent' => '0', 'upper_percent' => '50'], ['label' => 'High', 'lower_percent' => '50', 'upper_percent' => '100']]];
        $first = $this->postJson('/api/v1/grading-scales', $d)->assertCreated()->assertJsonPath('data.version_no', 1)->json('data.id');
        $this->postJson('/api/v1/grading-scales', $d)->assertCreated()->assertJsonPath('data.version_no', 2);
        $this->getJson('/api/v1/grading-scales/'.$first)->assertOk()->assertJsonCount(2, 'data.bands');
        $d['bands'][1]['lower_percent'] = '49';
        $this->postJson('/api/v1/grading-scales', $d)->assertUnprocessable();
        $this->putJson('/api/v1/examination-rules', ['max_duration_seconds' => 1800, 'max_attempt_limit' => 1])->assertOk();
        $this->getJson('/api/v1/examination-rules')->assertOk()->assertJsonPath('data.max_duration_seconds', 1800);
        $this->browser($this->teacher);
        $this->postJson('/api/v1/examinations', $this->examData())->assertUnprocessable();
    }

    public function test_auditor_sees_metadata_but_paper_and_keys_require_separate_capabilities(): void
    {
        $v = $this->draft();
        $a = User::factory()->create();
        $this->role($a, 'auditor_quality_assurance', 'unit', [$this->f['department']]);
        $this->browser($a);
        $this->getJson('/api/v1/examinations')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/examination-revisions/'.$v['id'])->assertOk();
        $this->getJson('/api/v1/examination-revisions/'.$v['id'].'/paper')->assertForbidden();
        $q = DB::table('question_versions')->where('id', $v['questions'][0]['question_version_id'])->first();
        $this->getJson('/api/v1/questions/'.$q->question_id.'/versions/'.$q->id.'/keys')->assertForbidden();
    }

    public function test_seed_is_idempotent_and_preserves_deliberate_revocations(): void
    {
        $role = Role::query()->where('code', 'instructor')->firstOrFail();
        $pid = DB::table('permissions')->where('code', 'question_bank.keys')->value('id');
        $role->permissions()->detach($pid);
        $this->seed(BatchThreePermissionsSeeder::class);
        $this->getJson('/api/v1/question-types')->assertOk();
        $this->assertFalse($role->permissions()->where('permissions.id', $pid)->exists());
        $this->assertDatabaseCount('roles', 8);
        $this->assertDatabaseCount('question_types', 5);
    }

    public function test_audit_failure_rolls_back_new_question_and_keys(): void
    {
        DB::listen(function ($event): void {
            if (str_starts_with($event->sql, 'insert into `audit_logs`')) {
                throw new \RuntimeException('Fixture audit failure');
            }
        });
        $this->postJson('/api/v1/questions', $this->payload())->assertStatus(500);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('question_versions', 0);
        $this->assertDatabaseCount('question_choice_keys', 0);
    }

    public function test_attempt_history_blocks_paper_mutation_revision_clone_release_changes_and_eligibility_changes(): void
    {
        $f = ExaminationFixture::create();
        $this->browser($this->admin());
        $v = $this->getJson('/api/v1/examination-revisions/'.$f['revision'])->assertOk()->json('data');
        $this->patchJson('/api/v1/examination-revisions/'.$v['id'], ['expected_updated_at' => $v['updated_at'], 'title' => 'Cannot change'])->assertStatus(409);
        $this->putJson('/api/v1/examination-revisions/'.$v['id'].'/paper', ['expected_updated_at' => $v['updated_at'], 'questions' => [['question_version_id' => $f['questionVersion'], 'max_mark' => '10']]])->assertStatus(409);
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/cancel', ['expected_updated_at' => $v['updated_at']])->assertStatus(409);
        $this->putJson('/api/v1/examinations/'.$f['examination'].'/eligibilities', ['course_enrollment_id' => $f['enrollment'], 'status' => 'ineligible', 'reason' => 'Cannot rewrite history'])->assertStatus(409);
        DB::table('examination_revisions')->where('id', $v['id'])->update(['status' => 'approved']);
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/clone', ['expected_updated_at' => $v['updated_at']])->assertStatus(409);
        $this->assertDatabaseHas('responses', ['id' => $f['response']]);
        $this->assertDatabaseHas('examination_questions', ['id' => $f['paperQuestion'], 'max_mark' => '10.0000']);
    }

    public function test_unit_scope_union_cannot_bypass_category_course_id_filter(): void
    {
        $other = AcademicFixture::create('B');
        $manager = User::factory()->create();
        $this->capability('department_head', 'question_bank.manage');
        $this->role($manager, 'department_head', 'unit', [$this->f['department']]);
        $this->browser($manager);
        $this->postJson('/api/v1/question-categories', ['course_id' => $other['course'], 'name' => 'Forbidden category'])->assertNotFound();
        $this->assertDatabaseMissing('question_categories', ['name' => 'Forbidden category']);
    }

    public function test_editor_cannot_review_a_paper_created_by_someone_else(): void
    {
        $v = $this->draft();
        $editor = $this->admin();
        $this->browser($editor);
        $v = $this->patchJson('/api/v1/examination-revisions/'.$v['id'], ['expected_updated_at' => $v['updated_at'], 'title' => 'Edited by second author'])->assertOk()->json('data');
        $v = $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/submit', ['expected_updated_at' => $v['updated_at']])->assertOk()->json('data');
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/review', ['expected_updated_at' => $v['updated_at'], 'decision' => 'approve'])->assertForbidden();
        $this->assertDatabaseCount('examination_reviews', 0);
    }

    public function test_closed_offering_blocks_release_and_eligibility_even_after_approval(): void
    {
        $v = $this->approve($this->draft());
        DB::table('course_offerings')->where('id', $this->f['offering'])->update(['status' => 'closed']);
        $this->browser($this->admin());
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/publish', ['expected_updated_at' => $v['updated_at']])->assertUnprocessable();
        $this->putJson('/api/v1/examinations/'.$v['examination_id'].'/eligibilities', ['course_enrollment_id' => $this->f['enrollment'], 'status' => 'eligible'])->assertUnprocessable();
    }

    public function test_paper_rejects_wrong_course_duplicate_logical_question_and_stale_snapshot(): void
    {
        $v = $this->draft();
        $old = $v['questions'][0];
        $other = AcademicFixture::create('B');
        $admin = $this->admin();
        $this->browser($admin);
        $cat = DB::table('question_categories')->insertGetId(['course_id' => $other['course'], 'name' => 'Other course category']);
        $d = $this->payload();
        $d['question_category_id'] = $cat;
        $q = $this->postJson('/api/v1/questions', $d)->assertCreated()->json('data');
        $this->putJson('/api/v1/examination-revisions/'.$v['id'].'/paper', ['expected_updated_at' => $v['updated_at'], 'questions' => [['question_version_id' => $q['version_id'], 'max_mark' => '10']]])->assertUnprocessable();
        $own = DB::table('question_versions')->where('id', $old['question_version_id'])->first();
        $d = $this->payload();
        unset($d['question_category_id']);
        $d['expected_version_no'] = 1;
        $new = $this->postJson('/api/v1/questions/'.$own->question_id.'/versions', $d)->assertCreated()->json('data');
        $this->putJson('/api/v1/examination-revisions/'.$v['id'].'/paper', ['expected_updated_at' => $v['updated_at'], 'questions' => [['question_version_id' => $old['question_version_id'], 'max_mark' => '10'], ['question_version_id' => $new['version_id'], 'max_mark' => '10']]])->assertUnprocessable();
        $this->assertDatabaseHas('examination_questions', ['id' => $old['id'], 'question_version_id' => $old['question_version_id']]);
    }

    public function test_review_and_key_permissions_cannot_borrow_a_global_scope_from_an_unrelated_role(): void
    {
        $v = $this->draft();
        $other = AcademicFixture::create('B');
        $user = User::factory()->create();
        $this->role($user, 'department_head', 'unit', [$other['department']]);
        $this->role($user, 'ict_support_officer', 'global');
        $this->browser($user);
        $this->getJson('/api/v1/examinations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/examination-revisions/'.$v['id'].'/paper')->assertNotFound();
        $q = DB::table('question_versions')->where('id', $v['questions'][0]['question_version_id'])->first();
        $this->getJson('/api/v1/questions/'.$q->question_id.'/versions/'.$q->id.'/keys')->assertNotFound();
    }

    public function test_later_question_changes_do_not_leak_prompt_or_keys_into_audit(): void
    {
        $d = $this->payload();
        $d['prompt'] = 'PrivatePromptCannotAppearInAudit';
        $d['explanation'] = 'PrivateExplanationCannotAppearInAudit';
        $d['options'][0]['body'] = 'PrivateCorrectOptionText';
        $this->postJson('/api/v1/questions', $d)->assertCreated();
        $audit = json_encode(DB::table('audit_logs')->get());
        foreach (['PrivatePromptCannotAppearInAudit', 'PrivateExplanationCannotAppearInAudit', 'PrivateCorrectOptionText'] as $private) {
            $this->assertStringNotContainsString($private, $audit);
        }
    }

    public function test_incomplete_legacy_keys_cannot_enter_new_papers_and_invalid_filters_are_rejected(): void
    {
        $v = $this->draft();
        $qid = $v['questions'][0]['question_version_id'];
        DB::table('question_choice_keys')->whereIn('question_option_id', DB::table('question_options')->where('question_version_id', $qid)->select('id'))->delete();
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/submit', ['expected_updated_at' => $v['updated_at']])->assertUnprocessable();
        $this->assertDatabaseHas('examination_revisions', ['id' => $v['id'], 'status' => 'draft']);
        $this->getJson('/api/v1/examinations?status=published')->assertUnprocessable();
        $this->getJson('/api/v1/questions?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/questions?status=unknown')->assertUnprocessable();
    }

    public function test_renaming_a_child_category_preserves_omitted_parent(): void
    {
        $c = $this->postJson('/api/v1/question-categories', ['course_id' => (string) $this->f['course'], 'name' => 'Child rename', 'parent_id' => $this->category])->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/question-categories/'.$c, ['name' => 'New child name'])->assertOk()->assertJsonPath('data.parent_id', $this->category);
    }
}
