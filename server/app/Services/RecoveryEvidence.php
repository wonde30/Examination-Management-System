<?php

namespace App\Services;

use Illuminate\Database\Connection;

final class RecoveryEvidence
{
    public function folder(): string
    {
        $folder = storage_path('app/private/database-backups');
        if (is_link($folder)) {
            throw new \RuntimeException('Recovery folder cannot be a symlink.');
        }
        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new \RuntimeException('Cannot create recovery folder.');
        }
        if (PHP_OS_FAMILY !== 'Windows' && (fileperms($folder) & 0077) !== 0) {
            throw new \RuntimeException('Recovery folder must have private Unix permissions (0700).');
        }
        if (! is_writable($folder)) {
            throw new \RuntimeException('Recovery folder is not writable.');
        }

        return $folder;
    }

    public function write(string $name, array $payload): void
    {
        $path = $this->path($name);
        $key = (string) config('app.key');
        if ($key === '') {
            throw new \RuntimeException('APP_KEY is required for recovery evidence.');
        }
        $bytes = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $envelope = json_encode(['payload' => $payload, 'hmac' => hash_hmac('sha256', $bytes, $key)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $tmp = tempnam($this->folder(), '.evidence-');
        if ($tmp === false) {
            throw new \RuntimeException('Cannot allocate recovery evidence.');
        }
        try {
            if (! chmod($tmp, 0600) || file_put_contents($tmp, $envelope) !== strlen($envelope) || ! rename($tmp, $path)) {
                throw new \RuntimeException('Cannot store recovery evidence.');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    public function path(string $name): string
    {
        if (! preg_match('/^(?:[a-f0-9-]{36}\.manifest|restore-[1-9][0-9]*\.verification)\.json$/D', $name)) {
            throw new \RuntimeException('Invalid evidence name.');
        }
        $path = $this->folder().'/'.$name;
        if (is_link($path)) {
            throw new \RuntimeException('Evidence cannot be a symlink.');
        }

        return $path;
    }

    public function read(string $name): ?array
    {
        $path = $this->path($name);
        if (! is_file($path)) {
            return null;
        }
        if (filesize($path) > 1048576) {
            throw new \RuntimeException('Recovery evidence exceeds the supported bound.');
        }
        $envelope = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $key = (string) config('app.key');
        if ($key === '' || ! is_array($envelope['payload'] ?? null) || ! is_string($envelope['hmac'] ?? null) || ! hash_equals(hash_hmac('sha256', json_encode($envelope['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $key), $envelope['hmac'])) {
            throw new \RuntimeException('Recovery evidence integrity check failed.');
        }

        return $envelope['payload'];
    }

    public function schema(Connection $connection): array
    {
        $database = $connection->getDatabaseName();
        $rows = $connection->select('SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_TYPE AS type, TABLE_COLLATION AS collation_name, CREATE_OPTIONS AS create_options, TABLE_COMMENT AS table_comment FROM information_schema.tables WHERE table_schema = ? ORDER BY TABLE_NAME', [$database]);
        $schema = [];
        foreach ($rows as $row) {
            if ($row->type !== 'BASE TABLE' || $row->engine !== 'InnoDB' || ! preg_match('/^[a-zA-Z0-9_]+$/D', $row->name)) {
                throw new \RuntimeException('Recovery supports InnoDB base tables with conventional names only.');
            }
            // Compare semantic metadata. SHOW CREATE can add redundant CHARACTER SET clauses after import.
            $columns = $connection->select('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION,COLUMN_COMMENT FROM information_schema.columns WHERE table_schema = ? AND table_name = ? ORDER BY ORDINAL_POSITION', [$database, $row->name]);
            $indexes = $connection->select('SHOW INDEX FROM `'.$row->name.'`');
            $indexData = [];
            $primary = false;
            foreach ($indexes as $index) {
                $i = (array) $index;
                $primary = $primary || $i['Key_name'] === 'PRIMARY';
                $indexData[] = array_intersect_key($i, array_flip(['Non_unique', 'Key_name', 'Seq_in_index', 'Column_name', 'Collation', 'Sub_part', 'Null', 'Index_type', 'Comment', 'Index_comment', 'Visible', 'Expression']));
            }
            if (! $primary) {
                throw new \RuntimeException('Every snapshot table requires a primary key for deterministic row verification.');
            }
            usort($indexData, fn ($a, $b) => [$a['Key_name'], $a['Seq_in_index']] <=> [$b['Key_name'], $b['Seq_in_index']]);
            $foreign = $connection->select('SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA=? AND k.TABLE_NAME=? ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION', [$database, $row->name]);
            foreach ($foreign as $fk) {
                if ($fk->REFERENCED_TABLE_SCHEMA !== $database) {
                    throw new \RuntimeException('Cross-database foreign keys are outside isolated recovery scope.');
                }unset($fk->REFERENCED_TABLE_SCHEMA);
            }
            $checks = $connection->select("SELECT c.CONSTRAINT_NAME,c.CHECK_CLAUSE,t.ENFORCED FROM information_schema.check_constraints c JOIN information_schema.table_constraints t ON t.CONSTRAINT_SCHEMA=c.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME=c.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=? AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK' ORDER BY c.CONSTRAINT_NAME", [$database, $row->name]);
            $schema[$row->name] = hash('sha256', json_encode(['engine' => $row->engine, 'collation' => $row->collation_name, 'options' => $row->create_options, 'comment' => $row->table_comment, 'columns' => $columns, 'indexes' => $indexData, 'foreign_keys' => $foreign, 'checks' => $checks], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
        if (! $schema) {
            throw new \RuntimeException('Empty application schema is not a valid backup.');
        }

        return $schema;
    }

    public function integrity(Connection $connection): array
    {
        $database = $connection->getDatabaseName();
        $failures = [];
        $keys = $connection->select('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION', [$database]);
        $groups = [];
        foreach ($keys as $key) {
            $groups[$key->TABLE_NAME.'|'.$key->CONSTRAINT_NAME][] = $key;
        }
        $quote = function (string $name) {
            if (! preg_match('/^[a-zA-Z0-9_]+$/D', $name)) {
                throw new \RuntimeException('Unsupported constraint identifier.');
            }

            return '`'.$name.'`';
        };
        foreach ($groups as $identity => $columns) {
            $first = $columns[0];
            $joins = [];
            $present = [];
            foreach ($columns as $column) {
                $joins[] = 'c.'.$quote($column->COLUMN_NAME).'=p.'.$quote($column->REFERENCED_COLUMN_NAME);
                $present[] = 'c.'.$quote($column->COLUMN_NAME).' IS NOT NULL';
            }
            $sql = 'SELECT 1 AS violated FROM '.$quote($first->TABLE_NAME).' c LEFT JOIN '.$quote($first->REFERENCED_TABLE_NAME).' p ON '.implode(' AND ', $joins).' WHERE '.implode(' AND ', $present).' AND p.'.$quote($first->REFERENCED_COLUMN_NAME).' IS NULL LIMIT 1';
            if ($connection->selectOne($sql) !== null) {
                $failures[] = $identity;
            }
        }
        $checks = $connection->select("SELECT t.TABLE_NAME,c.CONSTRAINT_NAME,c.CHECK_CLAUSE FROM information_schema.check_constraints c JOIN information_schema.table_constraints t ON t.CONSTRAINT_SCHEMA=c.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME=c.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=? AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.TABLE_NAME,c.CONSTRAINT_NAME", [$database]);
        foreach ($checks as $check) {
            // Clause comes from the restored server's validated constraint metadata, never a request.
            if ($connection->selectOne('SELECT 1 AS violated FROM '.$quote($check->TABLE_NAME).' WHERE NOT ('.$check->CHECK_CLAUSE.') LIMIT 1') !== null) {
                $failures[] = $check->TABLE_NAME.'|'.$check->CONSTRAINT_NAME;
            }
        }

        return $failures;
    }

    public function rows(string $file, array $schema): array
    {
        $contexts = [];
        $counts = [];
        foreach ($schema as $name => $hash) {
            $contexts[$name] = hash_init('sha256');
            $counts[$name] = 0;
        }
        $in = fopen($file, 'rb');
        if (! is_resource($in)) {
            throw new \RuntimeException('Cannot read snapshot.');
        }
        try {
            while (($line = fgets($in, 16777218)) !== false) {
                if (strlen($line) > 16777216 || (! str_ends_with($line, "\n") && ! feof($in))) {
                    throw new \RuntimeException('Snapshot line exceeds the 16 MiB verification bound.');
                }
                if (! str_starts_with($line, 'INSERT INTO ')) {
                    continue;
                }
                if (! preg_match('/^INSERT INTO `([a-zA-Z0-9_]+)` /', $line, $matches) || ! isset($contexts[$matches[1]])) {
                    throw new \RuntimeException('Unexpected snapshot data statement.');
                }
                hash_update($contexts[$matches[1]], rtrim($line, "\r\n")."\n");
                $counts[$matches[1]]++;
            }
            if (! feof($in)) {
                throw new \RuntimeException('Snapshot read failed.');
            }
        } finally {
            fclose($in);
        }
        $out = [];
        foreach ($schema as $name => $hash) {
            $out[$name] = ['schema_sha256' => $hash, 'rows' => $counts[$name], 'data_sha256' => hash_final($contexts[$name])];
        }

        return $out;
    }
}
