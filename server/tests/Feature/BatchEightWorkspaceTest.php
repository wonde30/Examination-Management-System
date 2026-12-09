<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;

class BatchEightWorkspaceTest extends BatchTwoTestCase
{
    private function direct(User $user, string $permission, string $mode, array $units = []): void
    {
        $id = DB::table('user_permission_grants')->insertGetId(['user_id' => $user->id, 'permission_id' => DB::table('permissions')->where('code', $permission)->value('id'), 'scope_mode' => $mode, 'granted_by' => $this->admin()->id]);
        foreach ($units as $unit) {
            DB::table('permission_grant_units')->insert(['user_permission_grant_id' => $id, 'academic_unit_id' => $unit]);
        }
        app(AccessControl::class)->clearRequestCache();
    }

    public function test_academic_capabilities_follow_the_manage_grant_instead_of_the_view_grant(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $u = User::factory()->create();
        $this->direct($u, 'courses.view', 'global');
        $this->direct($u, 'courses.manage', 'unit', [$a['department']]);
        $this->browser($u);
        $data = collect($this->getJson('/api/v1/courses')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($data[$a['course']]['capabilities']['update']);
        $this->assertFalse($data[$b['course']]['capabilities']['update']);
        $this->assertFalse($data[$a['course']]['capabilities']['delete']);
        $this->patchJson('/api/v1/courses/'.$b['course'], ['name' => 'Bypass'])->assertNotFound();
        $this->patchJson('/api/v1/courses/'.$a['course'], ['name' => 'Allowed'])->assertOk();
    }

    public function test_referenced_labels_do_not_disclose_a_record_outside_its_own_read_scope(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $u = User::factory()->create();
        $this->direct($u, 'courses.view', 'global');
        $this->direct($u, 'academic_units.view', 'unit', [$a['department']]);
        $this->browser($u);
        $data = collect($this->getJson('/api/v1/courses')->assertOk()->json('data'))->keyBy('id');
        $this->assertStringContainsString('Fixture department A', $data[$a['course']]['references']['academic_unit_id']);
        $this->assertArrayNotHasKey('academic_unit_id', $data[$b['course']]['references']);
        $this->assertFalse($data[$a['course']]['capabilities']['update']);
    }

    public function test_student_profiles_keep_user_primary_keys_and_read_only_actions(): void
    {
        $a = AcademicFixture::create();
        $this->role($a['student'], 'student', 'self');
        $this->browser($a['student']);
        $this->getJson('/api/v1/students')->assertOk()->assertJsonPath('data.0.id', $a['student']->id)->assertJsonPath('data.0.user_id', $a['student']->id)->assertJsonPath('data.0.capabilities.update', false);
    }

    public function test_question_capabilities_keep_manage_and_key_scopes_separate_without_serializing_keys(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $admin = $this->admin();
        $this->browser($admin);
        $category = $this->postJson('/api/v1/question-categories', ['course_id' => $a['course'], 'name' => 'Safe category'])->assertCreated()->json('data.id');
        $question = $this->postJson('/api/v1/questions', ['question_category_id' => $category, 'type' => 'true_false', 'prompt' => 'Visible prompt', 'correct_answer' => false, 'explanation' => 'Secret explanation'])->assertCreated()->json('data.question_id');
        $u = User::factory()->create();
        $this->direct($u, 'question_bank.view', 'global');
        $this->direct($u, 'question_bank.manage', 'unit', [$a['department']]);
        $this->direct($u, 'question_bank.keys', 'unit', [$b['department']]);
        $this->browser($u);
        $r = $this->getJson('/api/v1/questions')->assertOk()->assertJsonPath('data.0.capabilities.revise', true)->assertJsonPath('data.0.capabilities.keys', false)->assertJsonPath('data.0.latest_prompt', 'Visible prompt');
        $this->assertStringNotContainsString('correct_answer', $r->getContent());
        $this->assertStringNotContainsString('Secret explanation', $r->getContent());
        $id = DB::table('question_versions')->where('question_id', $question)->value('id');
        $this->getJson('/api/v1/questions/'.$question.'/versions/'.$id.'/keys')->assertNotFound();
        $this->browser($admin);
        $this->postJson('/api/v1/questions/'.$question.'/archive', [])->assertOk();
        $this->getJson('/api/v1/questions')->assertOk()->assertJsonPath('data.0.capabilities.revise', false)->assertJsonPath('data.0.capabilities.archive', false);
    }

    public function test_question_summary_uses_version_number_even_when_valid_historical_ids_are_out_of_order(): void
    {
        $f = AcademicFixture::create();
        $admin = $this->admin();
        $this->browser($admin);
        $category = $this->postJson('/api/v1/question-categories', ['course_id' => $f['course'], 'name' => 'Historical versions'])->assertCreated()->json('data.id');
        $question = $this->postJson('/api/v1/questions', ['question_category_id' => $category, 'type' => 'essay', 'prompt' => 'Version one'])->assertCreated()->json('data.question_id');
        $type = DB::table('question_types')->where('code', 'essay')->value('id');
        DB::table('question_versions')->insert(['question_id' => $question, 'version_no' => 5, 'question_type_id' => $type, 'prompt' => 'Latest by version number', 'created_at' => now()]);
        DB::table('question_versions')->insert(['question_id' => $question, 'version_no' => 4, 'question_type_id' => $type, 'prompt' => 'Older despite larger ID', 'created_at' => now()]);
        $this->getJson('/api/v1/questions')->assertOk()->assertJsonPath('data.0.latest_version_no', 5)->assertJsonPath('data.0.latest_prompt', 'Latest by version number');
    }
}
