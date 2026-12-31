<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustConfiguredProxies;
use App\Models\User;
use App\Services\DeploymentReadiness;
use App\Support\ProxyAddresses;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

class BatchTwelveReleaseTest extends BatchTwoTestCase
{
    private function checks(): array
    {
        return collect(app(DeploymentReadiness::class)->check($this->admin()->id, true)['checks'])->pluck('passed', 'check')->all();
    }

    public function test_proxy_allowlist_rejects_catch_all_and_invalid_addresses(): void
    {
        foreach (['*', '**', 'REMOTE_ADDR', '0.0.0.0/0', '::/0', '127.0.0.1/33', '::1/129', 'user@host', '10.0.0.1/abc', ''] as $ip) {
            $this->assertFalse(ProxyAddresses::valid($ip), $ip);
        }
        foreach (['127.0.0.1', '::1', '10.0.0.0/24', '2001:db8::/48'] as $ip) {
            $this->assertTrue(ProxyAddresses::valid($ip), $ip);
        }
    }

    public function test_only_explicit_trusted_proxy_can_supply_scheme_port_and_client_ip_never_host(): void
    {
        config(['deployment.trusted_proxies' => ['127.0.0.1']]);
        $make = fn ($remote) => Request::create('http://exam.example.test/path', 'GET', [], [], [], ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => '192.0.2.8', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_PORT' => '443', 'HTTP_X_FORWARDED_HOST' => 'evil.example.test']);
        $middleware = new TrustConfiguredProxies;
        $trusted = $make('127.0.0.1');
        $middleware->handle($trusted, fn () => response('ok'));
        $this->assertTrue($trusted->isSecure());
        $this->assertSame('192.0.2.8', $trusted->ip());
        $this->assertSame('exam.example.test', $trusted->getHost());
        $other = $make('203.0.113.6');
        $middleware->handle($other, fn () => response('ok'));
        $this->assertFalse($other->isSecure());
        $this->assertSame('203.0.113.6', $other->ip());
        config(['deployment.trusted_proxies' => ['*']]);
        $bad = $make('127.0.0.1');
        $middleware->handle($bad, fn () => response('ok'));
        $this->assertFalse($bad->isSecure());
        Request::setTrustedProxies([], 0);
    }

    public function test_readiness_refuses_invalid_encryption_stateful_and_cookie_domain_settings(): void
    {
        config(['app.key' => 'base64:broken', 'session.encrypt' => false, 'sanctum.stateful' => ['https://exam.example.test'], 'cors.allowed_origins' => ['https://exam.example.test'], 'app.url' => 'https://api.example.test', 'session.domain' => null, 'deployment.trusted_proxies' => ['*']]);
        $c = $this->checks();
        foreach (['application_key_valid', 'session_payload_encrypted', 'stateful_domains_configured', 'cors_origins_stateful', 'session_domain_covers_spa_and_api', 'explicit_proxy_addresses'] as $key) {
            $this->assertFalse($c[$key], $key);
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'session.encrypt' => true, 'sanctum.stateful' => ['exam.example.test'], 'session.domain' => '.example.test', 'deployment.trusted_proxies' => []]);
        $c = $this->checks();
        foreach (['application_key_valid', 'session_payload_encrypted', 'stateful_domains_configured', 'cors_origins_stateful', 'session_domain_covers_spa_and_api', 'explicit_proxy_addresses'] as $key) {
            $this->assertTrue($c[$key], $key);
        }
    }

    public function test_production_scheduler_check_requires_recent_invocation_and_rejects_future_or_stale_values(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        Cache::forget('operations:scheduler:last_run');
        $this->assertFalse($this->checks()['scheduler_recent_heartbeat']);
        Cache::put('operations:scheduler:last_run', now('UTC')->toISOString(), 300);
        $this->assertTrue($this->checks()['scheduler_recent_heartbeat']);
        Cache::put('operations:scheduler:last_run', now('UTC')->subSeconds(121)->toISOString(), 300);
        $this->assertFalse($this->checks()['scheduler_recent_heartbeat']);
        Cache::put('operations:scheduler:last_run', now('UTC')->addMinute()->toISOString(), 300);
        $this->assertFalse($this->checks()['scheduler_recent_heartbeat']);
    }

    public function test_readiness_innodb_and_primary_key_check_reads_the_real_mysql_schema(): void
    {
        $c = $this->checks();
        $this->assertArrayHasKey('innodb_base_tables_with_primary_keys', $c);
        $this->assertTrue($c['innodb_base_tables_with_primary_keys']);

        $expected = array_column(json_decode(file_get_contents(base_path('docs/schema.json')), true), 'name');
        $rows = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->whereIn('TABLE_NAME', $expected)
            ->get(['TABLE_NAME', 'TABLE_TYPE', 'ENGINE']);
        $this->assertSame(count($expected), $rows->count());
        foreach ($rows as $row) {
            $this->assertSame('BASE TABLE', $row->TABLE_TYPE, $row->TABLE_NAME);
            $this->assertSame('InnoDB', $row->ENGINE, $row->TABLE_NAME);
        }

        $dropped = false;
        try {
            DB::statement('ALTER TABLE `roles` DROP PRIMARY KEY, ADD UNIQUE KEY `roles_id_key` (`id`)');
            $dropped = true;
            $this->assertFalse($this->checks()['innodb_base_tables_with_primary_keys']);
        } finally {
            if ($dropped) {
                DB::statement('ALTER TABLE `roles` DROP INDEX `roles_id_key`, ADD PRIMARY KEY (`id`)');
            }
        }
        $this->assertTrue($this->checks()['innodb_base_tables_with_primary_keys']);
    }

    public function test_report_discovery_is_paginated_in_sql_without_materializing_all_authorized_ids(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create();
        $this->browser($f['instructor']);
        $source = DB::table('examinations')->where('id', $f['examination'])->first();
        for ($n = 1; $n <= 30; $n++) {
            DB::table('examinations')->insert(['course_offering_id' => $source->course_offering_id, 'code' => 'BOUND-'.$n, 'created_by' => $source->created_by]);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $r = $this->getJson('/api/v1/report-examinations?per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.pagination.total', 31);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $unbounded = array_filter($queries, fn ($q) => str_starts_with(strtolower($q['query']), 'select `examinations`.`id` from `examinations`'));
        $this->assertCount(0, $unbounded);
        $this->getJson('/api/v1/report-examinations?per_page=101')->assertUnprocessable();
        $this->browser($f['student']);
        $this->getJson('/api/v1/report-examinations')->assertForbidden();
    }

    public function test_health_and_readiness_expose_no_secret_configuration_and_preserve_no_store(): void
    {
        $r = $this->getJson('/api/v1/health')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString((string) config('app.key'), $r->getContent());
        $r = $this->getJson('/api/v1/ready')->assertOk();
        $this->assertStringNotContainsString('DB_PASSWORD', $r->getContent());
    }

    public function test_all_eight_actor_identity_contracts_match_the_persisted_permission_matrix_without_tokens(): void
    {
        $this->assertSame(8, DB::table('roles')->count());
        $this->assertSame(107, DB::table('permissions')->count());
        foreach (DB::table('roles')->get() as $role) {
            $user = User::factory()->create();
            $mode = config('batch2_access.allowed_modes.'.$role->code)[0];
            $this->role($user, $role->code, $mode);
            $this->browser($user);
            $actual = $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonMissingPath('data.token')->assertJsonMissingPath('data.role')->json('data');
            $expected = DB::table('permissions')->join('permission_role', 'permissions.id', '=', 'permission_role.permission_id')->where('role_id', $role->id)->orderBy('code')->pluck('code')->all();
            $permissions = $actual['permissions'];
            sort($permissions);
            $this->assertSame($expected, $permissions, $role->code);
            $this->assertSame($mode, $actual['roles'][0]['scope_mode']);
        }
    }
}
