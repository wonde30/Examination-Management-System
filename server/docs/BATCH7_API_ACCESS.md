# Batch 7 API and access contract
All previous routes and envelopes remain. One new authenticated route:

GET /api/v1/backup-runs/{id}/verification

Requires an active user with GLOBAL backups.view, from a role or a direct grant. A unit/assigned scope cannot borrow a global grant from another permission. Existing middleware retains Sanctum stateful cookie authentication and browser-session requirements. A missing privilege returns 403; a missing record returns 404 after authorization; a guest is handled by the existing 401 contract.

The existing JSON envelope's data contains status and, when available, checked_at, table_count, row_count, mismatch_count and integrity_failure_count. Supported statuses are passed, failed, not_checked, unavailable and not_applicable. A backup record is not_applicable; an isolated restore without evidence is not_checked; evidence that cannot be validated is unavailable. These states never trigger an HTTP recovery process.

The global backups.manage boundary protects both existing recovery commands and exam:verify-restored-database. exam:verify-deployment requires global backups.view. No new capabilities or actor roles are seeded; direct and role permissions retain the additive union. No role-name authorization check is introduced in the SPA.

The recovery route/menu retains backups.view. The page offers read-only per-restore verification and handles loading, errors/retry, empty records and signed status/count summaries. Stale responses cannot replace a newer selected run. The backend validates every request independently. The existing 401/403 refresh, safe redirects and cookie lifecycle remain.

Exit codes: success 0; failed/refused or unready 1; missing/invalid required command identifiers 2. Console errors remain generic; trusted operators inspect protected server diagnostics. CLI JSON output is available for readiness and successful rechecks. Existing REST API versioning stays /api/v1.

The core normalized schema stays unchanged: backup_runs is the authoritative operation record with its existing source-backup foreign key. Immutable snapshot manifests and derived verification files are private operational evidence; they do not duplicate mutable user/role/permission attributes in domain tables.

Guest API requests with an HTML or absent JSON Accept header also receive the existing JSON 401 envelope. The bootstrap redirect callback prevents the framework from trying to resolve a nonexistent backend web login route before the API exception renderer runs. The SPA login and secure redirect behavior remain unchanged.
