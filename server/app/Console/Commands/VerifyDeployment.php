<?php

namespace App\Console\Commands;

use App\Services\DeploymentReadiness;
use Illuminate\Console\Command;

final class VerifyDeployment extends Command
{
    protected $signature = 'exam:verify-deployment {--actor=} {--production} {--json}';

    protected $description = 'Check deployment prerequisites without exposing credentials or certifying production acceptance.';

    public function handle(DeploymentReadiness $readiness): int
    {
        if (! ctype_digit((string) $this->option('actor'))) {
            $this->error('Provide an authorized --actor user ID.');

            return self::INVALID;
        }
        try {
            $result = $readiness->check((int) $this->option('actor'), (bool) $this->option('production'));
            if ($this->option('json')) {
                $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            } else {
                foreach ($result['checks'] as $check) {
                    $this->line(($check['passed'] ? 'PASS ' : 'FAIL ').$check['check']);
                }
            }

            return $result['ready'] ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Readiness check refused or failed. Inspect protected logs.');

            return self::FAILURE;
        }
    }
}
