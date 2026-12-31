<?php

namespace App\Services;

use App\Models\User;
use App\Support\ProxyAddresses;
use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DeploymentReadiness
{
    public function check(int $actor, bool $production = false): array
    {
        $user = User::query()->findOrFail($actor);
        app(AccessControl::class)->clearRequestCache();
        app(AccessControl::class)->require($user, 'backups.view', true);
        if (! $user->is_active) {
            abort(403);
        }
        $checks = [];
        $add = function (string $name, bool $passed) use (&$checks) {
            $checks[] = ['check' => $name, 'passed' => $passed];
        };
        $add('php_8_4_plus', PHP_VERSION_ID >= 80400);
        foreach (['pdo_mysql', 'bcmath', 'curl', 'dom', 'fileinfo', 'mbstring', 'xml', 'zip'] as $extension) {
            $add('extension_'.$extension, extension_loaded($extension));
        }
        $key = (string) config('app.key');
        $add('application_key_present', $key !== '');
        $decoded = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $add('application_key_valid', is_string($decoded) && Encrypter::supported($decoded, (string) config('app.cipher')));
        $add('laravel_13', str_starts_with(app()->version(), '13.'));
        $add('sanctum_installed', InstalledVersions::isInstalled('laravel/sanctum'));
        $add('sanctum_web_guard', config('sanctum.guard') === ['web']);
        $add('session_payload_encrypted', config('session.encrypt') === true);
        $proxies = config('deployment.trusted_proxies', []);
        $add('explicit_proxy_addresses', is_array($proxies) && array_all($proxies, ProxyAddresses::valid(...)));
        $add('session_driver_database', config('session.driver') === 'database');
        $add('session_cookie_httponly', config('session.http_only') === true);
        $add('session_samesite', in_array(config('session.same_site'), ['lax', 'strict'], true));
        $add('credentialed_cors', config('cors.supports_credentials') === true);
        $origins = config('cors.allowed_origins', []);
        $originValid = fn ($origin, $secure) => is_string($origin) && filter_var($origin, FILTER_VALIDATE_URL) !== false && parse_url($origin, PHP_URL_HOST) && ! parse_url($origin, PHP_URL_USER) && ! parse_url($origin, PHP_URL_PASS) && ! parse_url($origin, PHP_URL_QUERY) && ! parse_url($origin, PHP_URL_FRAGMENT) && in_array(parse_url($origin, PHP_URL_PATH), [null, '', '/'], true) && in_array(parse_url($origin, PHP_URL_SCHEME), $secure ? ['https'] : ['http', 'https'], true);
        $add('explicit_cors_origins', $origins !== [] && collect($origins)->every(fn ($origin) => $originValid($origin, $production)) && config('cors.allowed_origins_patterns', []) === []);
        $domains = config('sanctum.stateful', []);
        $validDomain = function ($domain): bool {
            if (! is_string($domain) || $domain === '' || str_contains($domain, '*') || str_contains($domain, '://')) {
                return false;
            }
            try {
                $p = parse_url('http://'.$domain);
            } catch (\Throwable) {
                return false;
            }

            return is_array($p) && isset($p['host']) && ! isset($p['user']) && ! isset($p['pass']) && ! isset($p['path']) && ! isset($p['query']) && ! isset($p['fragment']);
        };
        $validDomains = is_array($domains) && $domains !== [] && array_all($domains, $validDomain);
        $add('stateful_domains_configured', $validDomains);
        $authority = fn ($origin) => strtolower((string) parse_url((string) $origin, PHP_URL_HOST)).(parse_url((string) $origin, PHP_URL_PORT) ? ':'.parse_url((string) $origin, PHP_URL_PORT) : '');
        $add('cors_origins_stateful', $validDomains && $origins !== [] && collect($origins)->every(fn ($origin) => in_array($authority($origin), array_map('strtolower', $domains), true)));
        $apiHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $cookieDomain = ltrim(strtolower((string) config('session.domain')), '.');
        $covers = fn ($host) => $cookieDomain === '' ? $host === $apiHost : ($host === $cookieDomain || str_ends_with($host, '.'.$cookieDomain));
        $add('session_domain_covers_spa_and_api', $apiHost !== '' && $covers($apiHost) && collect($origins)->every(fn ($origin) => $covers(strtolower((string) parse_url((string) $origin, PHP_URL_HOST)))));
        try {
            $pdo = DB::connection()->getPdo();
            $add('mysql_pdo_driver', $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql');
            $add('validated_mysql_8_4_family', (bool) preg_match('/^8\.4\./', DB::selectOne('SELECT VERSION() AS version')->version));
            $add('foreign_key_checks_enabled', (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled === 1);
            $add('mysql_session_utc', DB::selectOne('SELECT @@SESSION.time_zone AS zone')->zone === '+00:00');
            $applied = DB::table('migrations')->pluck('migration')->all();
            $files = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')));
            $add('all_package_migrations_applied', array_diff($files, $applied) === []);
            $expected = array_column(json_decode(file_get_contents(base_path('docs/schema.json')), true), 'name');
            // Isolate the PK-sensitive recovery snapshot walk: a missing primary key must surface as
            // innodb_base_tables_with_primary_keys => false, never as an absent check key.
            try {
                $actual = array_keys(app(RecoveryEvidence::class)->schema(DB::connection()));
                $add('all_package_tables_present', array_diff($expected, $actual) === []);
            } catch (\Throwable) {
                $add('all_package_tables_present', false);
            }
            $schemaName = (string) DB::connection()->getDatabaseName();
            $engines = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', $schemaName)
                ->where('TABLE_TYPE', 'BASE TABLE')
                ->whereIn('TABLE_NAME', $expected)
                ->pluck('ENGINE', 'TABLE_NAME');
            $primaryKeys = DB::table('information_schema.TABLE_CONSTRAINTS')
                ->where('TABLE_SCHEMA', $schemaName)
                ->where('CONSTRAINT_TYPE', 'PRIMARY KEY')
                ->whereIn('TABLE_NAME', $expected)
                ->pluck('CONSTRAINT_TYPE', 'TABLE_NAME');
            $add('innodb_base_tables_with_primary_keys', collect($expected)->every(
                fn ($table) => ($engines[$table] ?? null) === 'InnoDB' && ($primaryKeys[$table] ?? null) === 'PRIMARY KEY'
            ));
        } catch (\Throwable) {
            // Total database failure must still expose both schema check keys as failed.
            $add('all_package_tables_present', false);
            $add('innodb_base_tables_with_primary_keys', false);
            $add('database_schema_checks', false);
        }
        foreach (['dump_binary', 'client_binary'] as $key) {
            $add('native_'.$key, $this->executable((string) config('recovery.'.$key)));
        }
        $add('native_process_support', function_exists('proc_open') && function_exists('proc_terminate'));
        try {
            $folder = app(RecoveryEvidence::class)->folder();
            $add('private_recovery_storage_writable', is_writable($folder));
        } catch (\Throwable) {
            $add('private_recovery_storage_writable', false);
        }
        if ($production) {
            $add('environment_production', app()->environment('production'));
            $add('debug_disabled', config('app.debug') === false);
            $add('session_cookie_secure', config('session.secure') === true);
            $add('application_origin_https', $originValid(config('app.url'), true));
            try {
                $heartbeat = Cache::get('operations:scheduler:last_run');
                $age = is_string($heartbeat) ? CarbonImmutable::parse($heartbeat, 'UTC')->diffInSeconds(now('UTC'), false) : null;
                $add('scheduler_recent_heartbeat', $age !== null && $age >= -10 && $age <= 120);
            } catch (\Throwable) {
                $add('scheduler_recent_heartbeat', false);
            }
        }

        return ['ready' => collect($checks)->every(fn ($c) => $c['passed']), 'mode' => $production ? 'production' : 'local', 'checks' => $checks, 'limits' => ['Configuration and local prerequisites only. Scheduler heartbeat proves invocation, not every job success. Not a penetration, capacity, offsite-retention, HTTPS reachability, public-suffix or university acceptance certification.']];
    }

    private function executable(string $binary): bool
    {
        if ($binary === '') {
            return false;
        }
        if (is_file($binary)) {
            return PHP_OS_FAMILY === 'Windows' || is_executable($binary);
        }
        if (strpbrk($binary, '/\\') !== false) {
            return false;
        }
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $path) {
            if (is_file($path.DIRECTORY_SEPARATOR.$binary) && is_executable($path.DIRECTORY_SEPARATOR.$binary)) {
                return true;
            }
        }

        return false;
    }
}
