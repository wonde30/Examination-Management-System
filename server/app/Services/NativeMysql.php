<?php

namespace App\Services;

class NativeMysql
{
    public function run(array $arguments, $input, $output, int $timeout): void
    {
        $stderr = tmpfile();
        if (! is_resource($stderr)) {
            throw new \RuntimeException('Cannot allocate native process diagnostics.');
        }
        $process = null;
        try {
            $process = @proc_open($arguments, [0 => $input, 1 => $output, 2 => $stderr], $pipes, null, null, ['bypass_shell' => true]);
            if (! is_resource($process)) {
                throw new \RuntimeException('Cannot start native MySQL client.');
            }
            $deadline = microtime(true) + max(1, min(3600, $timeout));
            while (true) {
                $status = proc_get_status($process);
                if (! $status['running']) {
                    if ($status['exitcode'] !== 0) {
                        throw new \RuntimeException('Native MySQL client failed. Check protected server configuration.');
                    }
                    break;
                }
                if (microtime(true) >= $deadline) {
                    throw new \RuntimeException('Native MySQL operation timed out.');
                }
                usleep(50000);
            }
        } finally {
            if (is_resource($process)) {
                $status = proc_get_status($process);
                if ($status['running']) {
                    $pid = $status['pid'];
                    if (PHP_OS_FAMILY === 'Windows') {
                        // On Windows, proc_terminate() calls TerminateProcess() which succeeds
                        // immediately, but proc_get_status()['running'] continues to report true
                        // until proc_close() reaps the handle. Skip the status-poll loop and
                        // go directly to proc_close(), which will return immediately.
                        proc_terminate($process);
                        // Safety net: if the PID is still alive after terminate (unexpected),
                        // force-kill the entire process tree before closing.
                        if ($pid > 0) {
                            @exec('taskkill /F /T /PID ' . (int) $pid . ' 2>NUL');
                        }
                    } else {
                        proc_terminate($process);
                        $until = microtime(true) + 1;
                        do {
                            usleep(50000);
                            $running = proc_get_status($process)['running'];
                        } while ($running && microtime(true) < $until);
                        if ($running) {
                            proc_terminate($process, 9);
                        }
                    }
                }
                proc_close($process);
            }
            fclose($stderr);
        }
    }
}
