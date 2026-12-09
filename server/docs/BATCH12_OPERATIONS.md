# Operations, incident handling and rollback

Use BATCH7_RECOVERY.md for the exact supported native backup/isolated restore/signed verification commands and failure boundaries. This batch retains the original schema, key-based evidence and API contracts. No production-database restore endpoint or automatic live rollback is introduced.

## Before an examination period

Verify time synchronization/UTC, approved windows/eligibility/attempt limits, independent review/release, granted scopes, actual student devices/network and an executed contingency policy. Inspect disk/DB capacity, HTTPS certificate expiry, backups/offsite retrieval, PHP/MySQL health, cache/session storage and scheduler/worker failure logs. Run exam:verify-deployment --production after the real cached configuration is active. Treat its scheduler heartbeat as invocation evidence only; inspect expire-attempt and reminder outputs/backlogs and alert when no recent heartbeat or commands fail.

Assign actual incident, academic-policy, recovery and hosting owners in the handover record. Approve RPO/RTO/retention and what to do if connectivity or a server failure affects an active examination. Software does not invent grace time, attempt refunds or a university resit policy. Deadlines remain authoritative even through a maintenance window. Avoid deployments/DDL/backups that conflict with active exam operations.

## Monitoring and triage

Use /api/v1/health for process liveness and /api/v1/ready for lightweight foundation DB readiness; they do not prove every table/task/functional workflow. Use the full CLI readiness/schema and scheduled-task checks for release acceptance. Correlate API failures using generated X-Request-ID and protected structured logs; never put passwords, CSRF tokens, answers or keys into incident screenshots/log exports. Audit history is immutable/read-only and follows its own audit.view scope.

For 401, check account/session/auth_version and reauthenticate through the SPA. For 403/404, inspect exact capability AND scope; do not grant broad roles simply to clear an error. For 409, read the current revision/status and reconcile deliberately; never blindly increment tokens. For 419/429, follow session/rate guidance rather than replaying workflow writes automatically. For uncertain marking/publication outcomes, inspect authoritative history before any new action. Preserve the last acknowledged answers; unsent in-memory drafts are not guaranteed after reload/device failure.

Inspect MySQL locks/slow queries, FPM worker saturation, scheduler batch backlog and network errors before increasing limits. Rate limits are current configuration, not certified campus sizing. The provided burst probe is 20 disposable clients by default in QA evidence, not a 100-user/whole-university capacity promise. Reports/exports have bounded extraction limits and can be more expensive than autosaves; profile the actual mixed workload.

## Backup and recovery drill

Take a trusted native backup with `exam:database-backup --actor=...`, retaining SQL AND signed manifest privately. Import only into an existing EMPTY isolated wu_examination_restore_* schema using `exam:database-restore-isolated` with explicit isolation confirmation. Recheck with `exam:verify-restored-database`; retain exit code, signed summary, measured duration/volume and a tamper-negative result. A restored target must stay disconnected from public workers/scheduler/mail. SQL contains sensitive account/session/academic data; hashes/HMAC are not encryption. Offsite encryption, retention and retrieval are operator responsibilities.

Preserve APP_KEY and the required original signing secrets through source updates/rollback. Old evidence cannot be verified after blind key rotation. Backups cover the documented InnoDB table scope, not arbitrary server grants/routines/events, external uploads or point-in-time/binlog recovery. Record these assets and their separate recovery procedure. A failed native import may leave a partial target; use a new empty target for the next drill instead of assuming SQL rollback.

## Source rollback for this release

Batch 12 changes no migrations or dependencies. A source/client rollback can retain the live DB and its current academic records. It is not a reason to restore an older database and discard acknowledged answers/grades.

1. Stop a release attempt if a blocking check fails. Record the exact source/build hashes and failure; arrange the approved no-active-exam maintenance window.
2. Preserve the current DB, APP_KEY, actual environments/private files and logs. Keep active queues/schedulers under the incident owner’s plan; avoid duplicate schedulers on old/new hosts.
3. Switch to the previous verified Batch 11 server/client artifact together, or restore the updater’s replaced-file backup and remove only reviewed Batch-12 additions using the patch manifest. Do not overwrite environments/runtime storage. Customized source needs its own reviewed merge/backup.
4. Rebuild the previous exact autoload/config/route/event caches for the retained real environment. Restart the actual PHP/long-running workers and serve its matching built client. Revalidate proxy/HTTPS/cookie configuration because old source has different proxy configuration support; use the known-good previous hosting profile.
5. Check health/ready/auth, scoped reads, stable attempts/acknowledged answers/grade/result publication and scheduler behavior. Record the rollback decision and recovery checkpoint. Never run migrate:fresh/refresh/rollback or key:generate to undo this source-only release.

An isolated QA rollback restored every exact Batch 11 baseline source file, booted/verified that source, checked all DB table fingerprints and APP_KEY unchanged, then reapplied Batch 12. This verifies the same-schema source/data path, not an atomic public Nginx release switch, host failure or data-disaster recovery. Those require the actual environment drill and signatures in GO_LIVE_STATUS.json.

## Handover record

Record release hash/date, source and runtime versions, real host/FPM/DB paths, secret-custody owner, approved actor/permission matrix, DB grants, scheduler/worker host, log/alert/disk policy, certificate renewal ownership, backup/offsite/restore evidence, approved RPO/RTO/capacity, university UAT decisions and rollback owner. Leave unknown fields pending; do not fabricate a signature or operational finding. All 38 FRs remain in FR_ACCEPTANCE.csv for actual university review.
