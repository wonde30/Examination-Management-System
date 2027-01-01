<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\ExaminationAuthoring;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\ExaminationFixture;

class BatchNineWorkspaceTest extends BatchTwoTestCase
{
    private function grant(User $user, string $code, string $mode = 'global', array $units = []): void
    {
        $id = DB::table('user_permission_grants')->insertGetId(['user_id' => $user->id, 'permission_id' => DB::table('permissions')->where('code', $code)->value('id'), 'scope_mode' => $mode, 'granted_by' => $this->admin()->id]);
        foreach ($units as $unit) {
            DB::table('permission_grant_units')->insert(['user_permission_grant_id' => $id, 'academic_unit_id' => $unit]);
        }
        app(AccessControl::class)->clearRequestCache();
    }

    private function data(array $f, string $code): array
    {
        $type = DB::table('examination_types')->insertGetId(['code' => $code, 'name' => 'Synthetic type']);

        return ['course_offering_id' => $f['offering'], 'code' => $code, 'title' => 'Synthetic '.$code, 'instructions' => 'NeverRevealPreparationInstructions', 'examination_type_id' => $type, 'starts_at' => '2026-03-02T10:00:00Z', 'ends_at' => '2026-03-02T12:00:00Z', 'duration_seconds' => 3600, 'attempt_limit' => 1, 'question_order' => 'fixed', 'weight_percent' => '25.0000', 'rounding_places' => 2];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 08:00:00', 'UTC'));
    }

    public function test_metadata_and_mutation_responses_respect_separate_paper_scope(): void
    {
        $f = AcademicFixture::create();
        $user = User::factory()->create();
        $this->grant($user, 'examinations.view');
        $this->grant($user, 'examinations.manage');
        $this->browser($user);
        $result = $this->postJson('/api/v1/examinations', $this->data($f, 'MASK'))->assertCreated()->assertJsonMissingPath('data.revision.instructions')->assertJsonMissingPath('data.revision.questions');
        $v = $result->json('data.revision');
        $this->assertFalse($v['capabilities']['paper']);
        $this->assertTrue($v['capabilities']['edit_settings']);
        $this->getJson('/api/v1/examination-revisions/'.$v['id'])->assertOk()->assertJsonMissingPath('data.instructions')->assertJsonMissingPath('data.questions');
        $this->patchJson('/api/v1/examination-revisions/'.$v['id'], ['expected_updated_at' => $v['updated_at'], 'title' => 'Metadata-only update'])->assertOk()->assertJsonMissingPath('data.instructions')->assertJsonMissingPath('data.questions');
        $this->getJson('/api/v1/examination-revisions/'.$v['id'].'/paper')->assertForbidden();
        $this->getJson('/api/v1/examinations')->assertOk()->assertJsonMissingPath('data.0.instructions')->assertJsonMissingPath('data.0.questions')->assertJsonPath('data.0.latest_revision.title', 'Metadata-only update');
    }

    public function test_global_view_cannot_enlarge_a_unit_release_or_manage_grant(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $owner = $this->admin();
        $one = app(ExaminationAuthoring::class)->create($owner, $this->data($a, 'UNIT-A'))['revision'];
        $two = app(ExaminationAuthoring::class)->create($owner, $this->data($b, 'UNIT-B'))['revision'];
        $u = User::factory()->create();
        $this->grant($u, 'examinations.view');
        $this->grant($u, 'examinations.manage', 'unit', [$a['department']]);
        $this->grant($u, 'examinations.release', 'unit', [$a['department']]);
        $this->browser($u);
        $this->getJson('/api/v1/examination-revisions/'.$one['id'])->assertOk()->assertJsonPath('data.capabilities.edit_settings', true)->assertJsonPath('data.capabilities.cancel', true);
        $this->getJson('/api/v1/examination-revisions/'.$two['id'])->assertOk()->assertJsonPath('data.capabilities.edit_settings', false)->assertJsonPath('data.capabilities.cancel', false);
        $this->postJson('/api/v1/examination-revisions/'.$two['id'].'/cancel', ['expected_updated_at' => $two['updated_at']])->assertNotFound();
    }

    public function test_creator_and_recorded_editor_cannot_receive_review_action_hints_or_review_their_own_revision(): void
    {
        $f = AcademicFixture::create();
        $creator = $this->admin();
        $exam = app(ExaminationAuthoring::class)->create($creator, $this->data($f, 'INDEPENDENCE'));
        $v = $exam['revision'];
        DB::table('examination_revisions')->where('id', $v['id'])->update(['status' => 'in_review']);
        $this->browser($creator);
        $this->getJson('/api/v1/examination-revisions/'.$v['id'])->assertOk()->assertJsonPath('data.capabilities.review', false);
        $this->postJson('/api/v1/examination-revisions/'.$v['id'].'/review', ['expected_updated_at' => $v['updated_at'], 'decision' => 'approve'])->assertForbidden();
        $editor = $this->admin();
        DB::table('examination_revisions')->where('id', $v['id'])->update(['status' => 'draft']);
        app(ExaminationAuthoring::class)->update($editor, $v['id'], ['expected_updated_at' => $v['updated_at'], 'title' => 'Edited']);
        DB::table('examination_revisions')->where('id', $v['id'])->update(['status' => 'in_review']);
        $this->browser($editor);
        $this->getJson('/api/v1/examination-revisions/'.$v['id'])->assertOk()->assertJsonPath('data.capabilities.review', false);
        $reviewer = $this->admin();
        $this->browser($reviewer);
        $this->getJson('/api/v1/examination-revisions/'.$v['id'])->assertOk()->assertJsonPath('data.capabilities.review', true);
    }

    public function test_attempts_lock_revision_actions_and_individual_eligibility_updates(): void
    {
        $f = ExaminationFixture::create();
        $this->browser($this->admin());
        $this->getJson('/api/v1/examination-revisions/'.$f['revision'])->assertOk()->assertJsonPath('data.capabilities.edit_settings', false)->assertJsonPath('data.capabilities.edit_paper', false)->assertJsonPath('data.capabilities.cancel', false)->assertJsonPath('data.capabilities.clone', false);
        $this->getJson('/api/v1/examinations/'.$f['examination'].'/eligibilities')->assertOk()->assertJsonPath('data.0.frozen', true)->assertJsonPath('data.0.can_update', true);
        $this->putJson('/api/v1/examinations/'.$f['examination'].'/eligibilities', ['course_enrollment_id' => $f['enrollment'], 'status' => 'ineligible', 'reason' => 'Blocked without an override reason'])->assertStatus(409);
    }

    public function test_all_eight_actor_metadata_and_configuration_boundaries_remain_dynamic(): void
    {
        $f = AcademicFixture::create();
        $owner = $this->admin();
        $v = app(ExaminationAuthoring::class)->create($owner, $this->data($f, 'MATRIX'))['revision'];
        foreach (['system_administrator', 'examination_officer', 'department_head', 'instructor', 'student', 'academic_dean', 'ict_support_officer', 'auditor_quality_assurance'] as $role) {
            $u = $role === 'instructor' ? $f['instructor'] : ($role === 'student' ? $f['student'] : User::factory()->create());
            $mode = in_array($role, ['department_head', 'academic_dean'], true) ? 'unit' : ($role === 'instructor' ? 'assigned' : ($role === 'student' ? 'self' : 'global'));
            $this->role($u, $role, $mode, $mode === 'unit' ? [$f['department']] : []);
            $this->browser($u);
            $allowed = ! in_array($role, ['student', 'ict_support_officer'], true);
            $r = $this->getJson('/api/v1/examination-revisions/'.$v['id']);
            $allowed ? $r->assertOk() : $r->assertForbidden();
            if ($allowed) {
                $paper = in_array($role, ['system_administrator', 'examination_officer', 'department_head', 'instructor'], true);
                $r->assertJsonPath('data.capabilities.paper', $paper);
                if (! $paper) {
                    $r->assertJsonMissingPath('data.instructions')->assertJsonMissingPath('data.questions');
                }
            }
            $configuration = $this->getJson('/api/v1/examination-rules');
            $allowed ? $configuration->assertOk() : $configuration->assertForbidden();
        }
    }

    public function test_search_and_pagination_never_expand_examination_scope(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $admin = $this->admin();
        app(ExaminationAuthoring::class)->create($admin, $this->data($a, 'VISIBLE'));
        app(ExaminationAuthoring::class)->create($admin, $this->data($b, 'HIDDEN'));
        $u = User::factory()->create();
        $this->grant($u, 'examinations.view', 'unit', [$a['department']]);
        $this->browser($u);
        $this->getJson('/api/v1/examinations?search=HIDDEN')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/examinations?search=VISIBLE&per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'VISIBLE');
        $this->getJson('/api/v1/examinations?status=published')->assertUnprocessable();
    }
}
