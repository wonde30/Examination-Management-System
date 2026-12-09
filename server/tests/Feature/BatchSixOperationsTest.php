<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationDispatch;
use App\Services\ReportExport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicFixture;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

class BatchSixOperationsTest extends BatchTwoTestCase
{
    public function test_selector_endpoints_apply_scope_and_publication_rechecks_changed_scope(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $head = User::factory()->create();
        $this->role($head, 'department_head', 'unit', [$a['department']]);
        $this->browser($head);
        $this->getJson('/api/v1/announcement-options')->assertOk();
        $this->getJson('/api/v1/report-examinations')->assertOk();
        $id = $this->postJson('/api/v1/announcements', ['title' => 'Scoped draft', 'body' => 'Text', 'audience_mode' => 'targeted', 'unit_ids' => [$a['department']]])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/managed-announcements')->assertOk()->assertJsonCount(1, 'data');
        $assignment = DB::table('role_user')->where('user_id', $head->id)->value('id');
        DB::table('user_unit_scopes')->where('role_user_id', $assignment)->update(['academic_unit_id' => $b['department']]);
        $this->postJson('/api/v1/announcements/'.$id.'/publication', ['action' => 'publish'])->assertForbidden();
        $this->assertNull(DB::table('announcements')->where('id', $id)->value('published_at'));
    }

    public function test_answer_report_options_require_the_underlying_grading_capability(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        DeliveryFixture::create();
        $target = User::factory()->create();
        $this->browser($this->admin());
        $pid = DB::table('permissions')->where('code', 'reports.answers')->value('id');
        $this->putJson('/api/v1/users/'.$target->id.'/direct-permissions/'.$pid, ['scope_mode' => 'global'])->assertOk();
        $this->browser($target);
        $this->getJson('/api/v1/report-examinations')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_direct_grant_enforces_its_own_scope_and_does_not_borrow_a_global_role(): void
    {
        $a = AcademicFixture::create('A');
        $b = AcademicFixture::create('B');
        $target = User::factory()->create();
        $this->role($target, 'ict_support_officer', 'global');
        $admin = $this->admin();
        $pid = DB::table('permissions')->where('code', 'courses.view')->value('id');
        $this->browser($admin);
        $this->putJson('/api/v1/users/'.$target->id.'/direct-permissions/'.$pid, ['scope_mode' => 'unit', 'unit_ids' => [$a['department']]])->assertOk();
        $this->browser($target);
        $this->getJson('/api/v1/courses')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['course']);
        $this->getJson('/api/v1/courses/'.$b['course'])->assertNotFound();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.direct_permissions.0.code', 'courses.view');
        $this->browser($admin);
        $this->deleteJson('/api/v1/users/'.$target->id.'/direct-permissions/'.$pid)->assertOk();
        $this->browser($target);
        $this->getJson('/api/v1/courses')->assertForbidden();
    }

    public function test_direct_grants_require_global_manager_and_valid_self_profiles(): void
    {
        $a = AcademicFixture::create();
        $pid = DB::table('permissions')->where('code', 'delivery.start')->value('id');
        $this->browser($this->admin());
        $this->putJson('/api/v1/users/'.$a['student']->id.'/direct-permissions/'.$pid, ['scope_mode' => 'global'])->assertUnprocessable();
        $this->putJson('/api/v1/users/'.$a['student']->id.'/direct-permissions/'.$pid, ['scope_mode' => 'self'])->assertOk();
        $this->browser($a['student']);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.direct_permissions.0.scope_mode', 'self');
        $this->putJson('/api/v1/users/'.$a['student']->id.'/direct-permissions/'.$pid, ['scope_mode' => 'self'])->assertForbidden();
    }

    public function test_role_grant_is_not_denied_by_removing_a_direct_grant(): void
    {
        $admin = $this->admin();
        $this->browser($admin);
        $pid = DB::table('permissions')->where('code', 'courses.view')->value('id');
        $this->putJson('/api/v1/users/'.$admin->id.'/direct-permissions/'.$pid, ['scope_mode' => 'global'])->assertOk();
        $this->deleteJson('/api/v1/users/'.$admin->id.'/direct-permissions/'.$pid)->assertOk();
        $this->getJson('/api/v1/courses')->assertOk();
    }

    public function test_notifications_are_personal_deduplicated_and_read_is_idempotent(): void
    {
        $a = $this->admin();
        $b = $this->admin();
        $d = app(NotificationDispatch::class);
        $d->one($a->id, 'test-event', 'test', 'Notice', 'Synthetic body');
        $d->one($a->id, 'test-event', 'test', 'Notice', 'Synthetic body');
        $d->one($b->id, 'other-event', 'test', 'Other', 'Private body');
        $this->browser($a);
        $id = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $this->patchJson('/api/v1/notifications/'.$id.'/read')->assertOk();
        $this->patchJson('/api/v1/notifications/'.$id.'/read')->assertOk();
        $other = DB::table('user_notifications')->where('user_id', $b->id)->value('id');
        $this->patchJson('/api/v1/notifications/'.$other.'/read')->assertNotFound();
        $this->assertDatabaseCount('user_notifications', 2);
    }

    public function test_target_dimensions_are_intersected_and_retraction_hides_announcement(): void
    {
        $f = AcademicFixture::create();
        $other = AcademicFixture::create('B');
        $this->role($f['student'], 'student', 'self');
        $this->role($other['student'], 'student', 'self');
        $role = DB::table('roles')->where('code', 'student')->value('id');
        $admin = $this->admin();
        $this->browser($admin);
        $id = $this->postJson('/api/v1/announcements', ['title' => 'Synthetic notice', 'body' => 'Exam guidance', 'audience_mode' => 'targeted', 'role_ids' => [$role], 'unit_ids' => [$f['department']]])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/announcements/'.$id.'/publication', ['action' => 'publish'])->assertOk();
        $this->browser($f['student']);
        $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->browser($other['student']);
        $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(0, 'data');
        $this->browser($admin);
        $this->postJson('/api/v1/announcements/'.$id.'/publication', ['action' => 'retract'])->assertOk();
        $this->browser($f['student']);
        $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unit_author_cannot_target_another_department_or_publish_globally(): void
    {
        $a = AcademicFixture::create();
        $b = AcademicFixture::create('B');
        $head = User::factory()->create();
        $this->role($head, 'department_head', 'unit', [$a['department']]);
        $this->browser($head);
        $base = ['title' => 'Notice', 'body' => 'Body'];
        $this->postJson('/api/v1/announcements', $base + ['audience_mode' => 'global'])->assertForbidden();
        $this->postJson('/api/v1/announcements', $base + ['audience_mode' => 'targeted', 'unit_ids' => [$b['department']]])->assertForbidden();
    }

    public function test_examination_release_and_reminder_hooks_never_disclose_keys_or_scores(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create();
        $this->browser($f['student']);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->artisan('exam:dispatch-reminders')->assertSuccessful();
        $count = DB::table('user_notifications')->count();
        $this->artisan('exam:dispatch-reminders')->assertSuccessful();
        $this->assertDatabaseCount('user_notifications', $count);
        $json = json_encode(DB::table('user_notifications')->get());
        foreach (['NeverDeliverRestrictedExplanation', 'correct_answer', 'raw_score'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    public function test_reports_use_scoped_permissions_and_export_requires_separate_right(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $a = DeliveryFixture::create();
        $b = DeliveryFixture::create('B');
        $head = User::factory()->create();
        $this->role($head, 'department_head', 'unit', [$a['department']]);
        $this->browser($head);
        $this->getJson('/api/v1/reports/examinations/'.$a['examination'].'/schedule')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/reports/examinations/'.$b['examination'].'/schedule')->assertNotFound();
        $this->getJson('/api/v1/reports/examinations/'.$a['examination'].'/answers')->assertForbidden();
        $pid = DB::table('permissions')->where('code', 'reports.export')->value('id');
        DB::table('permission_role')->where('role_id', DB::table('roles')->where('code', 'department_head')->value('id'))->where('permission_id', $pid)->delete();
        $this->getJson('/api/v1/reports/examinations/'.$a['examination'].'/schedule/export/csv')->assertForbidden();
    }

    public function test_native_exports_are_real_formats_and_formula_text_is_not_executable(): void
    {
        $e = app(ReportExport::class);
        [$csv] = $e->render([['name' => '=SUM(1,2)', 'text' => 'አማርኛ']], 'csv', 'Synthetic');
        $this->assertStringContainsString("'=SUM", $csv);
        [$xlsx] = $e->render([['name' => '=SUM(1,2)', 'text' => str_repeat('አ', 35000)]], 'xlsx', 'Synthetic');
        $p = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        file_put_contents($p, $xlsx);
        try {
            $z = new \ZipArchive;
            $this->assertTrue($z->open($p));
            $xml = $z->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('inlineStr', $xml);
            $this->assertStringNotContainsString('<f>', $xml);
            $this->assertStringContainsString('3/3', $xml);
            $z->close();
        } finally {
            unlink($p);
        }[$pdf] = $e->render([['code' => 'TEST', 'count' => '1', 'text' => 'አማርኛ']], 'pdf', 'Synthetic report');
        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_dashboard_widgets_follow_underlying_permissions_and_student_ownership(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create();
        $this->browser($f['student']);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonMissingPath('data.widgets.active_accounts')->assertJsonMissingPath('data.widgets.examinations')->assertJsonPath('data.widgets.own_attempts_by_status', []);
        $this->browser($f['reviewer']);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.widgets.examinations', 1);
        $this->browser($f['student']);
        $this->getJson('/api/v1/backup-runs')->assertForbidden();
    }

    public function test_notification_failure_rolls_back_release_transaction(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create();
        $this->browser($f['reviewer']);
        $v = $this->getJson('/api/v1/examination-revisions/'.$f['revision'])->assertOk()->json('data');
        DB::listen(function ($event) {
            if (str_contains($event->sql, 'insert into `user_notifications`')) {
                throw new \RuntimeException('Synthetic inbox failure');
            }
        });
        $this->postJson('/api/v1/examination-revisions/'.$f['revision'].'/unpublish', ['expected_updated_at' => $v['updated_at']])->assertStatus(500);
        $this->assertDatabaseHas('examination_revisions', ['id' => $f['revision'], 'status' => 'published']);
    }

    public function test_restore_refuses_operational_database_without_touching_it(): void
    {
        $admin = $this->admin();
        $this->artisan('exam:database-restore-isolated', ['--actor' => $admin->id, '--backup' => 1, '--to-database' => 'wu_examination_test', '--confirm-isolated-restore' => true])->assertFailed();
        $this->assertDatabaseCount('backup_runs', 0);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
