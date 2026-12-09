# Operations and recovery
Run the existing Laravel scheduler every minute (php artisan schedule:run via your scheduler). exam:dispatch-reminders is deduplicated and scheduled without overlapping. Publication/eligibility/result events write generic, key-free in-app notices inside the existing database transaction. Deadline reminders use a five-minute technical delivery window; this does not set an academic examination policy. Email/SMS/external messaging is not implemented.

Reports contain actual current records. Schedules/history/participation and published-result reports have different capability boundaries; answer reports never expose correctness keys. Dashboard widgets only appear when their underlying permissions allow the query. No demonstration performance values or fake scores are returned.

## Native backup and isolated restore
Install matching MySQL native mysqldump/mysql clients on the trusted PHP CLI host, and configure MYSQL_DUMP_BINARY and MYSQL_CLIENT_BINARY (absolute executable paths are supported). proc_open and native client availability are required. Choose an actual active user ID with global backups.manage; no actor ID is hardcoded.
```bash
php artisan exam:database-backup --actor=YOUR_USER_ID
php artisan exam:database-restore-isolated --actor=YOUR_USER_ID --backup=SUCCESSFUL_BACKUP_RUN_ID --to-database=wu_examination_restore_review --confirm-isolated-restore
```
Pre-create the separate EMPTY target schema and grant the configured MySQL CLI user access to it. Restore only accepts wu_examination_restore_* names and refuses the configured application database, test database and nonempty targets. It verifies the stored UUID filename and SHA-256 before use. No HTTP restore/download endpoint is supplied. The SPA displays metadata only.

Backups are actual SQL snapshots of application tables, not marker files. They include sensitive account hashes and records; keep private storage and filesystem access restricted. Files and temporary MySQL option files are mode 0600; credentials are not passed in argv, commands use argument arrays rather than shell interpolation, and generic errors omit native stderr. SQL covers tables, not external triggers, stored routines or events. Native options target MySQL 8.4; another MySQL-compatible engine needs separate client compatibility validation.

The source backup_run may appear as running inside its own point-in-time dump. The success metadata and subsequent audit are committed after the dump, so operational metadata is not expected to be identical in the restored snapshot. Source database records are never replaced by restore. A failed import can leave a partly populated isolated target; inspect/recreate that disposable target before retrying. Database transactions cannot undo filesystem writes or external MySQL processes. A process crash may require reconciling running metadata or orphan private artifacts. The mutex is local to this host, not a distributed recovery lock. Offsite retention, encryption at rest, key management, backup rotation, production cutover and disaster-recovery RTO/RPO remain deployment responsibilities.

After an isolated restore, validate row fingerprints, permissions, audit continuity and a staging login before designing any separately approved production cutover. Never treat a successful import alone as production recovery acceptance.
