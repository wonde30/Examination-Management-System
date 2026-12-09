<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DatabaseRecovery;
use App\Services\DeploymentReadiness;
use App\Services\NativeMysql;
use App\Services\RecoveryEvidence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Support\BatchTwoTestCase;

class BatchSevenRecoveryTest extends BatchTwoTestCase
{
    private array $files = [];

    private string $testStorage;

    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalStorage = app()->storagePath();
        $this->testStorage = sys_get_temp_dir().'/wu-recovery-test-'.Str::uuid();
        app()->useStoragePath($this->testStorage);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
        app()->useStoragePath($this->originalStorage);
        File::deleteDirectory($this->testStorage);
        parent::tearDown();
    }

    private function evidenceName(string $kind = 'manifest'): string
    {
        $name = (string) Str::uuid().'.'.$kind.'.json';
        $this->files[] = app(RecoveryEvidence::class)->path($name);

        return $name;
    }

    private function fakeNative(bool $empty = false): void
    {
        $this->app->instance(NativeMysql::class, new class($empty) extends NativeMysql
        {
            public function __construct(private bool $empty) {}

            public function run(array $arguments, $input, $output, int $timeout): void
            {
                if ($this->empty) {
                    return;
                }
                throw new \RuntimeException('Synthetic process failure');
            }
        });
    }

    public function test_api_guest_without_json_accept_receives_json_401_instead_of_a_missing_web_login_redirect(): void
    {
        $this->withHeaders(['Accept' => 'text/html'])->get('/api/v1/backup-runs/1/verification')
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')->assertHeader('Content-Type', 'application/json');
    }

    public function test_recovery_metadata_is_global_and_denied_to_all_other_proposal_roles(): void
    {
        $admin = $this->admin();
        $id = DB::table('backup_runs')->insertGetId(['operation' => 'backup', 'status' => 'succeeded', 'requested_by' => $admin->id]);
        foreach (['examination_officer', 'department_head', 'instructor', 'student', 'academic_dean', 'auditor_quality_assurance', 'ict_support_officer'] as $role) {
            $user = User::factory()->create();
            $this->role($user, $role, 'global');
            $this->browser($user);
            $this->getJson('/api/v1/backup-runs/'.$id.'/verification')->assertForbidden();
        }
        $this->browser($admin);
        $this->getJson('/api/v1/backup-runs/'.$id.'/verification')->assertOk()->assertJsonPath('data.status', 'not_applicable');
    }

    public function test_direct_global_view_grant_reads_evidence_without_authorizing_recovery_execution(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->browser($admin);
        $id = DB::table('backup_runs')->insertGetId(['operation' => 'restore', 'status' => 'succeeded', 'requested_by' => $admin->id]);
        $permission = DB::table('permissions')->where('code', 'backups.view')->value('id');
        $this->putJson('/api/v1/users/'.$user->id.'/direct-permissions/'.$permission, ['scope_mode' => 'global'])->assertOk();
        $this->browser($user);
        $this->getJson('/api/v1/backup-runs/'.$id.'/verification')->assertOk()->assertJsonPath('data.status', 'not_checked');
        $this->artisan('exam:database-backup', ['--actor' => $user->id])->assertFailed();
    }

    public function test_signed_summary_exposes_only_safe_counts_and_rejects_tampered_proof(): void
    {
        $admin = $this->admin();
        $id = DB::table('backup_runs')->insertGetId(['operation' => 'restore', 'status' => 'succeeded', 'requested_by' => $admin->id]);
        $e = app(RecoveryEvidence::class);
        $name = 'restore-'.$id.'.verification.json';
        $this->files[] = $e->path($name);
        $e->write($name, ['version' => 1, 'restore_id' => $id, 'status' => 'passed', 'checked_at' => '2026-10-27T00:00:00Z', 'table_count' => 73, 'row_count' => 91, 'mismatch_count' => 0, 'artifact' => 'PRIVATE-PATH', 'mismatched_tables' => ['PRIVATE-TABLE'], 'integrity_failures' => ['PRIVATE-CONSTRAINT']]);
        $this->browser($admin);
        $this->getJson('/api/v1/backup-runs/'.$id.'/verification')->assertOk()->assertJsonPath('data.row_count', 91)->assertDontSee('PRIVATE-PATH')->assertDontSee('PRIVATE-TABLE')->assertDontSee('PRIVATE-CONSTRAINT');
        $data = json_decode(file_get_contents($e->path($name)), true);
        $data['payload']['row_count'] = 92;
        file_put_contents($e->path($name), json_encode($data));
        $this->getJson('/api/v1/backup-runs/'.$id.'/verification')->assertOk()->assertJsonPath('data.status', 'unavailable');
    }

    public function test_manifest_signature_and_key_rotation_do_not_silently_accept_modified_evidence(): void
    {
        $e = app(RecoveryEvidence::class);
        $name = $this->evidenceName();
        $e->write($name, ['version' => 1, 'snapshot' => 'fixture']);
        $this->assertSame('fixture', $e->read($name)['snapshot']);
        config(['app.key' => 'different-key']);
        $this->expectException(\RuntimeException::class);
        $e->read($name);
    }

    public function test_invalid_evidence_path_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        app(RecoveryEvidence::class)->path('../outside.json');
    }

    public function test_ordered_insert_digests_cover_empty_tables_and_escaped_unicode_data(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'row-proof-');
        $this->files[] = $file;
        file_put_contents($file, "-- ignored\nINSERT INTO `users` (`id`, `name`) VALUES (1,'አ\\nB');\nINSERT INTO `users` (`id`, `name`) VALUES (2,'C');\n");
        $e = app(RecoveryEvidence::class);
        $a = $e->rows($file, ['empty' => 'schema-empty', 'users' => 'schema-user']);
        $this->assertSame(2, $a['users']['rows']);
        $this->assertSame(0, $a['empty']['rows']);
        $this->assertSame(hash('sha256', ''), $a['empty']['data_sha256']);
        file_put_contents($file, str_replace("(2,'C')", "(2,'D')", file_get_contents($file)));
        $this->assertNotSame($a['users']['data_sha256'], $e->rows($file, ['empty' => 'schema-empty', 'users' => 'schema-user'])['users']['data_sha256']);
    }

    public function test_native_failure_marks_run_failed_removes_option_files_and_releases_mutex(): void
    {
        $admin = $this->admin();
        $this->fakeNative();
        foreach ([1, 2] as $ignored) {
            try {
                app(DatabaseRecovery::class)->backup($admin->id);
                $this->fail('Failure was expected');
            } catch (\RuntimeException $e) {
                $this->assertSame('Synthetic process failure', $e->getMessage());
            }
        }
        $this->assertSame(2, DB::table('backup_runs')->where('status', 'failed')->count());
        $this->assertSame([], glob(app(RecoveryEvidence::class)->folder().'/.mysql-*'));
        $this->assertSame([], glob(app(RecoveryEvidence::class)->folder().'/*.sql.part'));
    }

    public function test_empty_native_dump_is_not_registered_as_a_successful_backup(): void
    {
        $admin = $this->admin();
        $this->fakeNative(true);
        try {
            app(DatabaseRecovery::class)->backup($admin->id);
            $this->fail('Empty backup accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Empty snapshot', $e->getMessage());
        }
        $this->assertSame(1, DB::table('backup_runs')->where('status', 'failed')->count());
        $this->assertSame(0, DB::table('backup_runs')->where('status', 'succeeded')->count());
    }

    public function test_invalid_or_production_restore_target_is_refused_before_native_execution(): void
    {
        $admin = $this->admin();
        $this->fakeNative();
        foreach ([config('database.connections.mysql.database'), 'mysql', 'wu_examination_restore_x;DROP DATABASE x'] as $target) {
            try {
                app(DatabaseRecovery::class)->restore($admin->id, 1, $target);
                $this->fail('Unsafe target accepted');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('separate', $e->getMessage());
            }
        }
        $this->assertDatabaseCount('backup_runs', 0);
    }

    public function test_production_readiness_rejects_insecure_configuration_without_leaking_secrets(): void
    {
        $admin = $this->admin();
        config(['app.debug' => true, 'app.url' => 'http://localhost:8000', 'session.secure' => false]);
        $result = app(DeploymentReadiness::class)->check($admin->id, true);
        $this->assertFalse($result['ready']);
        $checks = array_column($result['checks'], 'passed', 'check');
        $this->assertFalse($checks['debug_disabled']);
        $this->assertFalse($checks['session_cookie_secure']);
        $this->assertFalse($checks['application_origin_https']);
        $json = json_encode($result);
        $dbPassword = (string) config('database.connections.mysql.password');
        // Only check for password leak if password is non-empty (empty string matches everything)
        if ($dbPassword !== '') {
            $this->assertStringNotContainsString($dbPassword, $json);
        }
        $this->assertStringNotContainsString((string) config('app.key'), $json);
    }

    public function test_verification_commands_validate_required_identifiers(): void
    {
        $this->artisan('exam:verify-restored-database')->assertExitCode(2);
        $this->artisan('exam:verify-deployment')->assertExitCode(2);
    }
}
