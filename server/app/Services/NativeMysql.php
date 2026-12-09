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
                if (proc_get_status($process)['running']) {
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
                proc_close($process);
            }
            fclose($stderr);
        }
    }
}
