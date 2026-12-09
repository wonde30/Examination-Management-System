<?php

namespace App\Console\Commands;

use App\Services\DatabaseRecovery;
use Illuminate\Console\Command;

final class DatabaseRestoreIsolated extends Command
{
    protected $signature = 'exam:database-restore-isolated {--actor=} {--backup=} {--to-database=} {--confirm-isolated-restore}';

    protected $description = 'Restore a verified package backup only into a separate existing EMPTY restore-test schema.';

    public function handle(DatabaseRecovery $r): int
    {
        if (! $this->option('confirm-isolated-restore') || ! ctype_digit((string) $this->option('actor')) || ! ctype_digit((string) $this->option('backup'))) {
            $this->error('Provide --actor, --backup, --to-database and --confirm-isolated-restore.');

            return self::INVALID;
        }try {
            $id = $r->restore((int) $this->option('actor'), (int) $this->option('backup'), (string) $this->option('to-database'));
            $this->info('Isolated restore succeeded. Operation ID: '.$id);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Isolated restore refused or failed. Operational database was not a valid target. Inspect protected logs.');

            return self::FAILURE;
        }
    }
}
