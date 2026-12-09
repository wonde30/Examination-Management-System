<?php

namespace App\Console\Commands;

use App\Services\DatabaseRecovery;
use Illuminate\Console\Command;

final class VerifyRestoredDatabase extends Command
{
    protected $signature = 'exam:verify-restored-database {--actor=} {--restore=} {--to-database=}';

    protected $description = 'Compare an isolated restored schema and ordered table rows with the signed backup manifest.';

    public function handle(DatabaseRecovery $recovery): int
    {
        if (! ctype_digit((string) $this->option('actor')) || ! ctype_digit((string) $this->option('restore'))) {
            $this->error('Provide --actor, --restore and --to-database.');

            return self::INVALID;
        }
        try {
            $proof = $recovery->verify((int) $this->option('actor'), (int) $this->option('restore'), (string) $this->option('to-database'));
            $this->line(json_encode($proof, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Verification refused or failed. Inspect trusted logs; no operational database was a valid target.');

            return self::FAILURE;
        }
    }
}
