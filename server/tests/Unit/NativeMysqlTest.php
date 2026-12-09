<?php

namespace Tests\Unit;

use App\Services\NativeMysql;
use Tests\TestCase;

class NativeMysqlTest extends TestCase
{
    private function runNative(string $script, int $timeout = 2): string
    {
        $in = fopen('php://temp', 'r+');
        $out = tmpfile();
        try {
            app(NativeMysql::class)->run([PHP_BINARY, '-r', $script], $in, $out, $timeout);
            rewind($out);

            return stream_get_contents($out);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function test_process_success_keeps_stdout(): void
    {
        $this->assertSame('complete', $this->runNative('echo "complete";'));
    }

    public function test_process_failure_does_not_include_sensitive_stderr(): void
    {
        try {
            $this->runNative('fwrite(STDERR,"SENSITIVE-DIAGNOSTIC");exit(7);');
            $this->fail('Expected process failure');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('SENSITIVE-DIAGNOSTIC', $e->getMessage());
        }
    }

    public function test_timeout_terminates_the_native_process(): void
    {
        $start = microtime(true);
        try {
            $this->runNative('sleep(20);', 1);
            $this->fail('Expected timeout');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('timed out', $e->getMessage());
            $this->assertLessThan(4, microtime(true) - $start);
        }
    }

    public function test_missing_executable_fails_with_a_sanitized_exception(): void
    {
        $in = fopen('php://temp', 'r+');
        $out = tmpfile();
        try {
            app(NativeMysql::class)->run(['/definitely-missing-wu-client/mysql'], $in, $out, 1);
            $this->fail('Expected missing executable failure');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Cannot start native', $e->getMessage());
            $this->assertStringNotContainsString('definitely-missing', $e->getMessage());
        } finally {
            fclose($in);
            fclose($out);
        }
    }
}
