# Native recovery, signed manifests and verification

## 1. Prerequisites
Use the preserved Laravel 13/PHP 8.4+/MySQL PDO stack. The implementation is validated with MySQL 8.4, not every engine that accepts the MySQL PDO driver. Install matching trusted mysql and mysqldump executables on the PHP CLI host. proc_open must be available. Configure MYSQL_DUMP_BINARY, MYSQL_CLIENT_BINARY and optionally MYSQL_OPERATION_TIMEOUT (default 300; effective bound 1–3600 seconds). Paths with spaces must be quoted in .env. Windows example values:
```dotenv
MYSQL_DUMP_BINARY="C:/Program Files/MySQL/MySQL Server 8.4/bin/mysqldump.exe"
MYSQL_CLIENT_BINARY="C:/Program Files/MySQL/MySQL Server 8.4/bin/mysql.exe"
MYSQL_OPERATION_TIMEOUT=300
```
Use your actual installation path, host, credentials and grants. The native clients use TCP and a private --defaults-file, avoiding inherited option-file settings. If MYSQL_ATTR_SSL_CA is configured in PDO options, native clients use that CA with VERIFY_IDENTITY. Do not disable certificate checks to work around a hostname mismatch.

The actor must be an existing active user with global backups.manage. A role name or frontend button cannot substitute for server authorization. backups.view alone permits safe metadata/readiness viewing, not execution. Do not hardcode an administrator ID.

## 2. Take a new backup
Prevent DDL and deployments during backup: do not run ALTER, DROP, RENAME, TRUNCATE, migrations or concurrent schema changes. Concurrent normal InnoDB DML can continue; mysqldump supplies a consistent transaction. Metadata is checked before and after the dump, but that check does not replace the no-DDL requirement.
```bash
php artisan exam:database-backup --actor=YOUR_AUTHORIZED_USER_ID
```
The command returns a backup operation ID. It writes UUID.v7.sql and UUID.manifest.json into private database-backups storage. Keep BOTH together. SQL is an actual native snapshot. The signed manifest binds the operation ID and SQL SHA-256 to semantic schema fingerprints, per-table ordered INSERT digests and row counts. Row evidence is computed from the dump itself, rather than a later live query that could observe another transaction.

Only InnoDB base tables with primary keys, conventional identifiers and foreign keys within the same database are supported for verified snapshots. Views, non-InnoDB tables, cross-database references and tables without primary keys are refused. Routines, triggers, events, server grants and external files are outside the table-backup scope. The application package has 72 tables plus the migration ledger. Do not assume this backs up every server object.

## 3. Prepare an isolated empty target
Create a separate schema named wu_examination_restore_REVIEWNAME and grant the configured CLI account access to it through your trusted database administrator. The target must already exist and contain no tables/views. Do not connect application workers, the scheduler or a public application instance to it. Example names are placeholders, not actual institutional records.
```sql
CREATE DATABASE wu_examination_restore_review CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
Grant only the privileges your reviewed import and verification require. This document does not issue grants against your real server. The operational and test databases are invalid targets, even if their names happen to match a restore prefix.

## 4. Restore and automatically verify
```bash
php artisan exam:database-restore-isolated --actor=YOUR_AUTHORIZED_USER_ID --backup=BACKUP_OPERATION_ID --to-database=wu_examination_restore_review --confirm-isolated-restore
```
Before import the service verifies the stored filename and SQL hash and validates the signed manifest for new backups. It imports only to the isolated target. For new snapshots, success also requires a second native data dump of the restored database to match every table's row digest and the semantic schema metadata. It explicitly checks for foreign-key orphans and rows that violate CHECK clauses. A client exit code alone is insufficient.

Schema comparison uses columns/defaults/charset/collation, index definitions, foreign keys/rules, checks/enforcement and table options. It excludes AUTO_INCREMENT counters and cardinality statistics. MySQL can add redundant CHARACTER SET clauses after import; equivalent metadata should not be rejected because SHOW CREATE text differs. It preserves material schema differences rather than removing arbitrary SQL text.

The verification result is signed privately and audited. HTTP/SPA views reveal status, check time and counts only; table/constraint failure names remain in trusted private evidence/audit context. No row contents, SQL, password hashes, native stderr, artifact paths or target names are returned by the verification endpoint.

## 5. Recheck an existing isolated restore
Keep DDL/DML away from the target during verification.
```bash
php artisan exam:verify-restored-database --actor=YOUR_AUTHORIZED_USER_ID --restore=RESTORE_OPERATION_ID --to-database=wu_examination_restore_review
```
The target must match that restore's recorded target. The command updates the latest signed check and audit event. It does not overwrite source application rows. A changed row, schema difference, orphan or violated check yields a failing exit code. A past pass proves a specific checkpoint, not continuing health after later writes.

## 6. Legacy compatibility
Batch 6 UUID.sql backups remain hash-checked and restorable to isolated empty targets. They have no signed per-table manifest, so the UI says Not checked. Reverification refuses to invent evidence for them. Take a new Batch 7 backup for full automatic verification. New UUID.v7.sql backups require their matching manifest; deleting it is an error, never a legacy fallback.

## 7. Failure and security boundaries
Temporary option files and dumps are private, mode 0600 on Unix. Resources, mutexes and option files are released on handled failures; failed operation metadata is retained. Processes have bounded timeouts and termination cleanup. A local host mutex prevents overlapping recovery operations on that host. This is not a distributed recovery lock; use one designated recovery host or a separately reviewed deployment lock.

A failed import can leave a partially populated isolated schema. Inspect it and use a NEW empty schema for the next drill; never assume rollback has undone native SQL. Filesystem/native-process effects cannot be rolled back by a Laravel transaction. A process kill, disk failure or database outage may leave running metadata or orphan artifacts requiring trusted reconciliation. Native stderr remains protected and generic failures avoid exposing connection details. A failed evidence/audit write does not make a recovery certified.

The manifest key derives from the existing APP_KEY. Preserve it securely outside this source package. Key rotation makes old signed evidence unverifiable; do not rotate blindly, remove signatures or downgrade new artifacts. This release does not implement a multi-key signature migration. Archive the required original secrets securely with your recovery policy. Hashes/HMAC provide integrity, not encryption; SQL contains sensitive account hashes, sessions and records. Offsite encryption, retention, rotation and access controls remain operational responsibilities.

Restored snapshots can contain old sessions, authentication epochs and queued jobs. Keep the target isolated. Before any separately reviewed production cutover, plan session invalidation, credential handling, queues, schedulers, cutover/rollback, uploads, app secrets and offsite recovery. There is deliberately no production-database restore or web download/restore endpoint.

## 8. Limits and cost
Each row is emitted separately with complete columns and primary-key order, increasing dump size. Verification creates a second private temporary data dump and scans it; reserve disk and time for both operations. A single dump line beyond 16 MiB is refused. This is a full-snapshot integrity drill, not a point-in-time/binlog replay engine, replication failover service or RTO/RPO certification. Validate production volumes and restore duration before setting operational objectives.

If a recheck cannot complete (for example, the native client is unavailable), the service attempts to replace an older passing proof with a signed Unavailable result. No counts are invented. Comparison failures retain their explicit Failed proof. A storage/database outage can prevent recording new evidence, so operators must still inspect command exit codes and protected logs; an older timestamp never proves continuing health.
