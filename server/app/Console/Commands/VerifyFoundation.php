<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class VerifyFoundation extends Command
{
    protected $signature = 'exam:verify';

    protected $description = 'Verify runtime, MySQL schema, reference values, UTC and cache without creating academic data';

    public function handle(): int
    {
        $failures = 0;
        $check = function (bool $passed, string $label) use (&$failures): void {
            $this->line(($passed ? 'PASS ' : 'FAIL ').$label);
            if (! $passed) {
                $failures++;
            }
        };
        $check(version_compare(PHP_VERSION, '8.4.0', '>='), 'PHP >= 8.4');
        foreach (['bcmath', 'curl', 'dom', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml', 'zip'] as $extension) {
            $check(extension_loaded($extension), 'Extension '.$extension);
        }
        $check(is_file(base_path('composer.lock')), 'Dependency lockfile present');
        $check(is_string(config('app.key')) && config('app.key') !== '', 'Application key configured');
        $check(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 'Application uses UTC');

        try {
            $check(DB::connection()->getDriverName() === 'mysql', 'MySQL connection');
            $version = (string) DB::selectOne('SELECT VERSION() AS version')->version;
            $check((bool) preg_match('/^8\.4\./', $version) && ! str_contains(strtolower($version), 'mariadb'), 'MySQL 8.4.x server');
            $timezone = (string) DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone;
            $check(in_array($timezone, ['+00:00', 'UTC'], true), 'Database session uses UTC');

            $manifest = json_decode(file_get_contents(database_path('schema_manifest.json')), true, flags: JSON_THROW_ON_ERROR);
            $missing = [];
            foreach ($manifest as $table => $columns) {
                if (! Schema::hasTable($table)) {
                    $missing[] = $table;

                    continue;
                }
                foreach (array_diff($columns, Schema::getColumnListing($table)) as $column) {
                    $missing[] = $table.'.'.$column;
                }
            }
            $check($missing === [], 'All package tables and expected columns exist');
            if ($missing !== []) {
                $this->line('Missing: '.implode(', ', $missing));
            }
            $roles = ['system_administrator', 'examination_officer', 'department_head', 'instructor', 'student', 'academic_dean', 'ict_support_officer', 'auditor_quality_assurance'];
            $types = ['mcq', 'true_false', 'matching', 'short_answer', 'essay'];
            $check(DB::table('roles')->whereIn('code', $roles)->count() === 8, 'Eight proposal actors seeded');
            $check(DB::table('question_types')->whereIn('code', $types)->count() === 5, 'Five proposal question types seeded');
            $frCodes = array_map(fn (int $n): string => sprintf('fr_%02d', $n), range(1, 38));
            $check(DB::table('permissions')->whereIn('code', $frCodes)->count() === 38, '38 FR capability references seeded');

            $key = 'foundation-check:'.Str::uuid();
            try {
                Cache::put($key, 'ready', 10);
                $check(Cache::get($key) === 'ready', 'Configured cache can store and retrieve');
            } finally {
                Cache::forget($key);
            }
        } catch (Throwable $exception) {
            $check(false, 'Dependency verification failed ('.$exception::class.'). Check local configuration and run migrations/seeders.');
        }

        if ($failures > 0) {
            $this->error("Foundation verification failed: {$failures} check(s).");

            return self::FAILURE;
        }

        $this->info('Foundation verification passed. This does not certify authentication, examination workflows, load capacity or recovery.');

        return self::SUCCESS;
    }
}
