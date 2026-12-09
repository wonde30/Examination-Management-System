<?php

namespace App\Services;

use App\Models\BackupRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pdo\Mysql;

final class DatabaseRecovery
{
    public function __construct(private RecoveryEvidence $evidence, private NativeMysql $native) {}

    private function authorize(int $actor, string $permission = 'backups.manage'): User
    {
        $user = User::query()->findOrFail($actor);
        app(AccessControl::class)->clearRequestCache();
        app(AccessControl::class)->require($user, $permission, true);
        if (! $user->is_active) {
            abort(403);
        }
        if (config('database.default') !== 'mysql') {
            throw new \RuntimeException('MySQL is required.');
        }

        return $user;
    }

    private function lock()
    {
        $path = $this->evidence->folder().'/.operation.lock';
        if (is_link($path)) {
            throw new \RuntimeException('Recovery lock cannot be a symlink.');
        }
        $lock = fopen($path, 'c');
        if (! is_resource($lock)) {
            throw new \RuntimeException('Cannot open recovery lock.');
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new \RuntimeException('Another recovery operation is running on this host.');
        }
        chmod($path, 0600);

        return $lock;
    }

    private function defaults(): string
    {
        $c = config('database.connections.mysql');
        $quote = fn ($s) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $s).'"';
        $path = tempnam($this->evidence->folder(), '.mysql-');
        if ($path === false) {
            throw new \RuntimeException('Cannot allocate native option file.');
        }
        $bytes = "[client]\nprotocol=TCP\nhost=".$quote($c['host'])."\nport=".(int) $c['port']."\nuser=".$quote($c['username'])."\npassword=".$quote($c['password'])."\ndefault-character-set=utf8mb4\n";
        $ca = $c['options'][Mysql::ATTR_SSL_CA] ?? null;
        if (is_string($ca) && $ca !== '') {
            if (! is_readable($ca)) {
                unlink($path);
                throw new \RuntimeException('Native MySQL TLS CA is unreadable.');
            }
            $bytes .= "ssl-mode=VERIFY_IDENTITY\nssl-ca=".$quote($ca)."\n";
        }
        if (! chmod($path, 0600) || file_put_contents($path, $bytes) !== strlen($bytes)) {
            unlink($path);
            throw new \RuntimeException('Cannot secure native option file.');
        }

        return $path;
    }

    private function dump(string $database, string $destination, bool $dataOnly = false): void
    {
        $defaults = null;
        $input = null;
        $output = null;
        try {
            $defaults = $this->defaults();
            $input = fopen('php://temp', 'r+');
            $output = fopen($destination, 'xb');
            if (! is_resource($input) || ! is_resource($output) || ! chmod($destination, 0600)) {
                throw new \RuntimeException('Cannot allocate private dump streams.');
            }
            $args = [(string) config('recovery.dump_binary'), '--defaults-file='.$defaults, '--single-transaction', '--quick', '--no-tablespaces', '--skip-add-drop-table', '--skip-comments', '--skip-triggers', '--set-gtid-purged=OFF', '--hex-blob', '--skip-extended-insert', '--complete-insert', '--order-by-primary', '--skip-add-locks', '--skip-disable-keys'];
            if ($dataOnly) {
                $args[] = '--no-create-info';
            }
            $args[] = $database;
            $this->native->run($args, $input, $output, (int) config('recovery.timeout_seconds'));
        } finally {
            foreach ([$input, $output] as $stream) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            if ($defaults !== null && is_file($defaults)) {
                unlink($defaults);
            }
        }
    }

    private function start(User $actor, string $operation, ?int $source = null, ?string $artifact = null): int
    {
        return DB::table('backup_runs')->insertGetId(['operation' => $operation, 'source_backup_id' => $source, 'artifact_reference' => $artifact, 'status' => 'running', 'requested_by' => $actor->id, 'started_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
    }

    private function finish(int $id, User $actor, array $values): void
    {
        DB::transaction(function () use ($id, $actor, $values) {
            DB::table('backup_runs')->where('id', $id)->update([...$values, 'completed_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
            app(AuditService::class)->record('database.'.$values['status'], BackupRun::query()->findOrFail($id), $actor, [], ['operation_id' => $id, 'status' => $values['status']]);
        });
    }

    private function failed(?int $id, User $actor): void
    {
        if ($id === null) {
            return;
        }
        try {
            $this->finish($id, $actor, ['status' => 'failed', 'error_message' => 'Recovery failed. Inspect trusted console configuration; isolated targets may contain partial data.']);
        } catch (\Throwable $auditFailure) {
            // Failure bookkeeping must not depend on a healthy audit writer.
            DB::table('backup_runs')->where('id', $id)->update(['status' => 'failed', 'completed_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'error_message' => 'Recovery failed; audit recording also failed. Trusted operator review required.']);
            report($auditFailure);
        }
    }

    public function backup(int $actor): int
    {
        $user = $this->authorize($actor);
        $lock = $this->lock();
        $id = null;
        $file = (string) Str::uuid();
        $part = $this->evidence->folder().'/'.$file.'.v7.sql.part';
        $final = $this->evidence->folder().'/'.$file.'.v7.sql';
        try {
            $id = $this->start($user, 'backup');
            $schema = $this->evidence->schema(DB::connection());
            $this->dump((string) config('database.connections.mysql.database'), $part);
            if (filesize($part) < 1 || $schema !== $this->evidence->schema(DB::connection())) {
                throw new \RuntimeException('Empty snapshot or concurrent schema change refused.');
            }
            $tables = $this->evidence->rows($part, $schema);
            $sha = hash_file('sha256', $part);
            $this->evidence->write($file.'.manifest.json', ['version' => 1, 'format' => 'mysql-sql-row-digests-v1', 'backup_id' => $id, 'sha256' => $sha, 'created_at' => now('UTC')->toISOString(), 'tables' => $tables]);
            if (! rename($part, $final)) {
                throw new \RuntimeException('Cannot finalize backup.');
            }
            $this->finish($id, $user, ['status' => 'succeeded', 'artifact_reference' => $file.'.v7.sql', 'sha256' => $sha]);

            return $id;
        } catch (\Throwable $e) {
            foreach ([$part, $final, $this->evidence->path($file.'.manifest.json')] as $path) {
                if (is_file($path) && ! is_link($path)) {
                    unlink($path);
                }
            }
            $this->failed($id, $user);
            throw $e;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function source(int $backup): array
    {
        $source = DB::table('backup_runs')->where('id', $backup)->where('operation', 'backup')->where('status', 'succeeded')->firstOrFail();
        if (! preg_match('/^[a-f0-9-]{36}(?:\.v7)?\.sql$/D', (string) $source->artifact_reference)) {
            throw new \RuntimeException('Invalid stored backup reference.');
        }
        $file = $this->evidence->folder().'/'.$source->artifact_reference;
        if (is_link($file) || ! is_file($file) || ! is_string($source->sha256) || ! hash_equals($source->sha256, hash_file('sha256', $file))) {
            throw new \RuntimeException('Backup integrity check failed.');
        }
        $manifest = $this->evidence->read(substr($source->artifact_reference, 0, 36).'.manifest.json');
        if (str_ends_with($source->artifact_reference, '.v7.sql') && $manifest === null) {
            throw new \RuntimeException('A Batch 7 backup requires its signed manifest.');
        }
        if ($manifest !== null && (($manifest['version'] ?? null) !== 1 || ($manifest['format'] ?? null) !== 'mysql-sql-row-digests-v1' || ($manifest['backup_id'] ?? null) !== $source->id || ($manifest['sha256'] ?? null) !== $source->sha256 || ! is_array($manifest['tables'] ?? null))) {
            throw new \RuntimeException('Backup manifest does not match the stored backup.');
        }

        return [$source, $file, $manifest];
    }

    private function target(string $target)
    {
        if (! preg_match('/^wu_examination_restore_[a-z0-9_]{1,40}$/D', $target) || in_array($target, [config('database.connections.mysql.database'), 'wu_examination_test'], true)) {
            throw new \RuntimeException('A separate wu_examination_restore_* target is required.');
        }
        $connection = config('database.connections.mysql');
        $connection['database'] = $target;
        config(['database.connections.isolated_restore' => $connection]);
        DB::purge('isolated_restore');

        return DB::connection('isolated_restore');
    }

    private function verificationUnavailable(User $actor, int $restore, int $backup): void
    {
        try {
            $this->evidence->write('restore-'.$restore.'.verification.json', ['version' => 1, 'restore_id' => $restore, 'backup_id' => $backup, 'status' => 'unavailable', 'checked_at' => now('UTC')->toISOString()]);
            app(AuditService::class)->record('database.restore_verification', BackupRun::query()->findOrFail($restore), $actor, [], ['restore_id' => $restore, 'status' => 'unavailable']);
        } catch (\Throwable $failure) {
            report($failure);
        }
    }

    private function verifySnapshot(User $actor, int $restore, string $target, array $manifest): array
    {
        $temp = $this->evidence->folder().'/.verify-'.Str::uuid().'.sql.part';
        $proofRecorded = false;
        try {
            $schema = $this->evidence->schema($this->target($target));
            $this->dump($target, $temp, true);
            $actual = $this->evidence->rows($temp, $schema);
            $expected = $manifest['tables'];
            $mismatch = [];
            foreach (array_unique([...array_keys($actual), ...array_keys($expected)]) as $name) {
                if (($actual[$name] ?? null) !== ($expected[$name] ?? null)) {
                    $mismatch[] = $name;
                }
            }
            $integrity = $this->evidence->integrity($this->target($target));
            $proof = ['version' => 1, 'restore_id' => $restore, 'backup_id' => $manifest['backup_id'], 'status' => ($mismatch || $integrity) ? 'failed' : 'passed', 'checked_at' => now('UTC')->toISOString(), 'table_count' => count($actual), 'row_count' => array_sum(array_column($actual, 'rows')), 'mismatch_count' => count($mismatch), 'mismatched_tables' => $mismatch, 'integrity_failure_count' => count($integrity), 'integrity_failures' => $integrity];
            $this->evidence->write('restore-'.$restore.'.verification.json', $proof);
            app(AuditService::class)->record('database.restore_verification', BackupRun::query()->findOrFail($restore), $actor, [], ['restore_id' => $restore, 'status' => $proof['status'], 'mismatch_count' => count($mismatch), 'mismatched_tables' => $mismatch]);
            $proofRecorded = true;
            if ($mismatch || $integrity) {
                throw new \RuntimeException('Restored schema or data differs from the signed snapshot manifest.');
            }

            return $proof;
        } catch (\Throwable $failure) {
            if (! $proofRecorded) {
                $this->verificationUnavailable($actor, $restore, $manifest['backup_id']);
            }
            throw $failure;
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }DB::purge('isolated_restore');
        }
    }

    public function restore(int $actor, int $backup, string $target): int
    {
        $user = $this->authorize($actor);
        $lock = $this->lock();
        $id = null;
        $defaults = null;
        $input = null;
        $output = null;
        try {
            $connection = $this->target($target);
            $connection->getPdo();
            if ((int) $connection->selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = ?', [$target])->n !== 0) {
                throw new \RuntimeException('Restore target must already exist and be empty.');
            }
            [$source,$file,$manifest] = $this->source($backup);
            $id = $this->start($user, 'restore', $backup, 'isolated:'.$target);
            $defaults = $this->defaults();
            $input = fopen($file, 'rb');
            $output = tmpfile();
            if (! is_resource($input) || ! is_resource($output)) {
                throw new \RuntimeException('Cannot allocate native import streams.');
            }
            $this->native->run([(string) config('recovery.client_binary'), '--defaults-file='.$defaults, '--binary-mode=1', '--database='.$target], $input, $output, (int) config('recovery.timeout_seconds'));
            if ($manifest !== null) {
                $this->verifySnapshot($user, $id, $target, $manifest);
            }
            $this->finish($id, $user, ['status' => 'succeeded', 'sha256' => $source->sha256]);

            return $id;
        } catch (\Throwable $e) {
            $this->failed($id, $user);
            throw $e;
        } finally {
            foreach ([$input, $output] as $stream) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            if ($defaults !== null && is_file($defaults)) {
                unlink($defaults);
            }
            DB::purge('isolated_restore');
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function verify(int $actor, int $restore, string $target): array
    {
        $user = $this->authorize($actor);
        $lock = $this->lock();
        try {
            $this->target($target);
            $run = DB::table('backup_runs')->where('id', $restore)->where('operation', 'restore')->firstOrFail();
            if ($run->artifact_reference !== 'isolated:'.$target) {
                throw new \RuntimeException('Target does not match this restore operation.');
            }
            try {
                [,,$manifest] = $this->source($run->source_backup_id);
            } catch (\Throwable $failure) {
                $this->verificationUnavailable($user, $restore, $run->source_backup_id);
                throw $failure;
            }
            if ($manifest === null) {
                throw new \RuntimeException('Legacy backup has no signed row manifest. Take a new Batch 7 backup for automatic verification.');
            }

            return $this->verifySnapshot($user, $restore, $target, $manifest);
        } finally {
            DB::purge('isolated_restore');
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function summary(User $actor, int $id): array
    {
        $this->authorize($actor->id, 'backups.view');
        $run = DB::table('backup_runs')->where('id', $id)->firstOrFail();
        if ($run->operation !== 'restore') {
            return ['status' => 'not_applicable'];
        }
        try {
            $proof = $this->evidence->read('restore-'.$id.'.verification.json');
            if ($proof === null) {
                return ['status' => 'not_checked'];
            }
            if (($proof['version'] ?? null) !== 1 || ($proof['restore_id'] ?? null) !== $id) {
                throw new \RuntimeException('Invalid verification identity.');
            }

            return array_intersect_key($proof, array_flip(['status', 'checked_at', 'table_count', 'row_count', 'mismatch_count', 'integrity_failure_count']));
        } catch (\Throwable) {
            return ['status' => 'unavailable'];
        }
    }
}
