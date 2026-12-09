<?php

namespace App\Console\Commands;

use App\Services\DatabaseRecovery;
use Illuminate\Console\Command;

final class DatabaseBackup extends Command
{
    protected $signature = 'exam:database-backup {--actor= : Active user ID with global backups.manage}';

    protected $description = 'Create an actual private native MySQL table backup and audit its result.';

    public function handle(DatabaseRecovery $r): int
    {
        if (! ctype_digit((string) $this->option('actor'))) {
            $this->error('--actor must be an active authorized user ID.');

            return self::INVALID;
        }try {
            $id = $r->backup((int) $this->option('actor'));
            $this->info('Backup succeeded. Operation ID: '.$id);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Backup failed. Inspect protected logs and native-client configuration.');

            return self::FAILURE;
        }
    }
}
