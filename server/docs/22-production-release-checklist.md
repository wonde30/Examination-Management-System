# Production Release Checklist — WU Examination Management System

**Document ID**: PROMPT-27
**Date**: 2026-12-08
**Source of truth**: `docs/20-comprehensive-end-to-end-audit.md` (§§1–21), `docs/21-real-browser-uat-results.md`, `docs/UAT_ENVIRONMENT.md`, `GO_LIVE_STATUS.json`, `FR_ACCEPTANCE.csv`, `NFR_ACCEPTANCE.csv`
**Application state**: preserved. No source code, schema, migration, seed or UAT record was changed for this document.

This is a release-planning and acceptance document. It does not deploy, does not modify infrastructure, and does not record any approval that has not been given.

---

## 0. Stop condition

- No application source code has been modified.
- No production deployment has been performed.
- No stakeholder approval has been fabricated.
- All open gates below are reported as open.

---

## 1. Residual audit findings AUD-10 to AUD-14

All five remain **OPEN** as a low-severity polish/hardening backlog. None is individually production-blocking; none was closed without evidence. Evidence for each is source inspection plus the Prompt 25/26 regression gates (backend 218 passed / 1,951 assertions; frontend 144 passed / 30 files; type-check, lint and build exit 0).

| ID | Severity | Current status | Business/technical impact | Must fix before production? | Minimum necessary action |
| --- | --- | --- | --- | --- | --- |
| AUD-10 | Low | OPEN | Auth pages and several panels still hand-roll red/amber classes instead of the shared `.banner-success/.banner-error/.banner-warn` classes; same semantic event looks different across roles. | No, on its own. Recommended before go-live for consistency. | Adopt the three shared classes on `LoginPage`, `ForgotPasswordPage`, `ResetPasswordPage` and the remaining inline panels. No logic change. |
| AUD-11 | Low | OPEN | Tab-like controls (`QuestionBankPage`, `ExaminationConfigurationPage`, `ExaminationDetailPage`) use `aria-pressed` toggle buttons; state is exposed but there is no arrow-key roving tabindex. | No. | Either document the pressed-button pattern or implement the full tablist pattern with arrow keys. Decide one; do not leave it ambiguous. |
| AUD-12 | Low | OPEN | Mobile drawer uses `inert` when closed and an overlay, but Tab can leave the open drawer into the page behind it (TASK-05 not started). | No for desktop-first rollout; yes if mobile is a supported exam client. | Trap focus while open and restore focus to the toggle on close. |
| AUD-13 | Low | OPEN | Client hardcodes `+03:00` / `EAT` in `src/lib/examinations.ts` while the backend exposes `EXAM_DISPLAY_TIMEZONE` (default `Africa/Addis_Ababa`). | No for the current deployment. | Return the display timezone from `/auth/me` or a config endpoint and format with `Intl.DateTimeFormat`. |
| AUD-14 | Low | OPEN | Forgot-password rate limit is keyed by email only; a third party can consume a victim's 3/min quota and briefly delay a legitimate reset. No enumeration is possible. | Recommended before production as a security-hardening item, but not a blocker: nuisance-level only. | Add a per-IP limiter alongside the per-email limiter in `AuthController::forgotPassword()`. |

**Production requirement for AUD-10 to AUD-14**: none blocks release on its own. AUD-14 is the only one with a security dimension; it is nuisance-level and does not create an authentication bypass, authorization bypass, IDOR, injection, CSRF bypass or answer-key leak (all verified clean in §21.1). They are carried as a small hardening backlog into the first post-release patch.

---

## 2. Production release gates

Status values: `PASS` = verified with evidence; `PARTIAL` = partially verified; `PENDING` = not yet executed; `BLOCKED` = cannot proceed without an external decision or resource.

| # | Gate | Required evidence | Current status | Responsible owner | Blocks release? |
| --- | --- | --- | --- | --- | --- |
| G-01 | Functional verification (38 FRs) | `FR_ACCEPTANCE.csv` rows with actual input/setup, observed result, tester, date, defect reference; automated suite green. | PARTIAL — 34 verified, 3 partially verified, 1 defective-then-resolved, 0 missing at code level; manual UAT rows still `NOT EXECUTED`. | Examination Officer + QA | Yes |
| G-02 | End-to-end UAT | Real-browser UAT record (`21-real-browser-uat-results.md`), all 38 FR rows executed, defect log closed. | PARTIAL — main lifecycle verified in browser; void/incident path, backup/restore and accessibility not exercised. | University UAT team | Yes |
| G-03 | Security approval | Security probe results (`security-result.json`), RBAC matrix (77 combinations), CSRF/IDOR/injection checks, hardening backlog disposition. | PARTIAL — auth/RBAC/CSRF/IDOR/injection pass; AUD-14 and `X-Powered-By` suppression open. | Security reviewer / ICT | Yes (security sign-off) |
| G-04 | Accessibility approval | Keyboard/focus evidence, screen-reader/axe/zoom/contrast results, device/browser matrix. | PENDING — keyboard/focus verified; no assistive-technology evidence. | Accessibility reviewer | Yes |
| G-05 | Performance and capacity | Query-count measurements, 50/100 read load results, 500-candidate staging plan executed, soak/disconnect/reconnect results. | PARTIAL — 50/100 reads pass locally; 500 unverified. | Performance/QA + DBA | Yes |
| G-06 | Backup and disaster recovery | Native backup + isolated restore + record comparison + offsite encrypted retrieval drill + RPO/RTO approval. | PARTIAL — native backup/restore pass on isolated DB; offsite drill not run. | Recovery owner + DBA | Yes |
| G-07 | Production infrastructure | Hosting topology, PHP-FPM/Nginx/MySQL provisioning, OS accounts, log rotation, disk alerts. | PENDING — templates exist; not executed on a real host. | Infrastructure/DevOps | Yes |
| G-08 | HTTPS and TLS | Public hostname, trusted certificate, chain/expiry, HSTS review, redirect, CSP, private-path denial. | PENDING — no public TLS verified. | Infrastructure/DevOps | Yes |
| G-09 | Database readiness | MySQL 8.4, all migrations applied, FK checks, UTC session, schema match (`docs/schema.json`), grants. | PASS in isolated QA — must be re-verified on the production instance. | DBA | Yes |
| G-10 | Queue workers and scheduled jobs | Scheduler cron installed, heartbeat within 120 s, `exam:expire-attempts` and `exam:dispatch-reminders` outputs/backlog reviewed, worker alignment if queued jobs used. | PENDING — code-supported, not configured/verified. | Operations owner | Yes |
| G-11 | Email and notification delivery | Production mail service (SES/SendGrid), SPF/DKIM, password-reset delivery test, notification dispatch test. | PENDING — backend code ready; no production mail service. | DevOps + Backend dev | Yes |
| G-12 | Monitoring and logging | Centralized logs, request IDs, error alerting, slow-query/lock monitoring, disk/DB growth alerts. | PENDING — not configured. | DevOps + Backend dev | Yes |
| G-13 | Deployment and rollback | Source/build hashes, atomic release switch, cache rebuild, rollback drill, maintenance window. | PARTIAL — same-schema source rollback verified in QA; public atomic switch not. | Release manager | Yes |
| G-14 | Data protection | APP_KEY custody, secret storage, audit immutability, redaction, PII handling, backup encryption. | PARTIAL — redaction and insert-only audit verified; offsite encryption pending. | Security + Recovery owner | Yes |
| G-15 | Operational support | Named incident/recovery/hosting owners, RPO/RTO/retention, handover record, contact matrix. | PENDING — template exists; owners not assigned. | Project manager | Yes |

**Acceptance criteria per gate** (applies to all rows above):
- Required evidence exists in a retained, reviewer-accessible location.
- The evidence was produced on the environment it claims to cover (no local evidence presented as production evidence).
- The responsible owner has recorded a date and signature/identity.
- No open defect of severity High or above affects the gate's scope.

---

## 3. University stakeholder acceptance

Roles below are the eight proposal actors. Two roles in the acceptance brief are not seeded roles and are mapped honestly (see `21-real-browser-uat-results.md` §1): **Registrar** is represented by `examination_officer` (closest administrative actor); **Grader/Verifier** is not a role — grading/correction are instructor permissions, independent verification/publication are officer/dean/department-head permissions, enforced per record.

| Stakeholder | Major verified workflows | Expected outcomes | Must approve before production? |
| --- | --- | --- | --- |
| System Administrator | Account lifecycle, role assignment, direct grants, audit read, backup records, deployment readiness, user administration. | Only authorized actions succeed; deactivation invalidates sessions; audit trail immutable; no bearer-token path. | Yes |
| Registrar (represented by Examination Officer) | Academic structure, offerings, eligibility, examination scheduling, reports, publication, notifications. | Eligible/ineligible candidates handled correctly; reports scoped; publication gated by independent approval. | Yes |
| Dean (college scope) | Unit-scoped dashboards/reports, review and publication at college scope, role scope validation. | College-level scope enforced; department-level dean assignment rejected (RBAC-07). | Yes |
| Department Head | Department-scoped academic and examination operations, review where granted. | Department scope enforced; no cross-department leakage. | Yes (for their unit) |
| Examination Officer | Examination authoring review, independent review, publication/revocation, monitoring, reports/export. | Separation of duties: author cannot review/publish own exam; publication requires independent approval record. | Yes |
| Instructor | Question bank, examination authoring, grading, correction, result calculation. | Append-only grades with reason; stale-revision 409; max-mark bound; no question keys without `question_bank.keys`. | Yes |
| Grader/Verifier (permission-based, not a role) | Manual marking, correction, calculation, independent verification, publication. | Calculator/grader excluded from review; publication requires independent approval; atomic replacement on re-publish. | Yes (via officer/dean/head) |
| Student | Discovery, eligibility feedback, attempt, autosave, refresh recovery, fault recovery, timer, submission, receipt, result view. | Only acknowledged saves survive; server-anchored deadline; no answer keys before marking; published results only. | Yes (representative) |

**Formal approval status**: none recorded. `FR_ACCEPTANCE.csv` and `NFR_ACCEPTANCE.csv` still show `NOT EXECUTED` / `PENDING APPROVAL` with no reviewer, date or signature. No approval is fabricated by this document.

**Stakeholders who must formally approve before production**: System Administrator, Registrar/Examination Officer, Dean, Department Head, Examination Officer, Instructor representative, Grader/Verifier representative (via the officer role), and a Student representative. At minimum, the System Administrator, Examination Officer, one Dean, one Department Head, one Instructor and one Student representative must sign off before any live examination is run.

---

## 4. Production deployment readiness

Inspected from `combined/deploy/production.env.reference`, `BATCH12_DEPLOYMENT.md`, `BATCH12_OPERATIONS.md` and `DeploymentReadiness`. No production infrastructure was touched.

### 4.1 Required production environment variables

From the reference (replace `exam.example.edu` with the approved real origin; never copy over an existing `.env`):

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://<approved-origin>`
- `FRONTEND_URL=https://<approved-origin>`
- `SANCTUM_STATEFUL_DOMAINS=<host[:port]>` (no scheme, no wildcards)
- `SESSION_DRIVER=database`
- `SESSION_ENCRYPT=true`
- `SESSION_SECURE_COOKIE=true`
- `SESSION_HTTP_ONLY=true`
- `SESSION_SAME_SITE=lax`
- `SESSION_DOMAIN=null` (host-only cookies for the single-origin profile)
- `DB_CONNECTION=mysql`
- `DB_TIMEZONE=+00:00` (and the DB host/port/database/username/password for the production instance)
- `CACHE_STORE=database`
- `QUEUE_CONNECTION=database` (if queued jobs are used; current in-app notifications are synchronous DB records)
- `TRUSTED_PROXIES=` (empty when Nginx terminates TLS into FastCGI; otherwise only the real proxy IPs/CIDRs)
- `VITE_API_ORIGIN=https://<approved-origin>` (set before `npm run build`; public, no secrets)
- `EXAM_DISPLAY_TIMEZONE` (backend, default `Africa/Addis_Ababa`) — also needs client consumption (AUD-13)

### 4.2 Secret management requirements

- `APP_KEY` must be preserved from the existing installation; never regenerate to "fix" a release.
- Database password, mail credentials, backup signing secrets and any offsite encryption key must live in a protected environment/configuration service, never in the repository, `.env` committed to VCS, logs or client bundles.
- No secret value is recorded in this document or in any audit document.
- Rotation requires a controlled, reviewed procedure; old evidence cannot be verified after a blind key rotation.

### 4.3 Database configuration

- MySQL 8.4 (validated family; PDO compatibility alone is not sufficient).
- All package migrations applied; `migrations` table matches `database/migrations/*.php`.
- All package tables present per `docs/schema.json`.
- Foreign-key checks enabled; session timezone UTC (`+00:00`).
- InnoDB, utf8mb4, restrict-on-delete FKs (no cascading deletes).
- Runtime DB account needs DML only, not schema administration; separate migration and recovery accounts.

### 4.4 Sanctum and session settings

- Stateful domains configured and non-empty, no wildcards/schemes.
- CORS origins explicit, non-empty, matching stateful domains; no origin patterns.
- Credentialed CORS enabled.
- Session: database driver, encrypted, HttpOnly, SameSite lax/strict, secure cookie in production.
- Session domain covers SPA and API host (or host-only for single origin).
- Bearer tokens explicitly rejected (`RequireBrowserSession`).

### 4.5 HTTPS configuration

- One HTTPS origin for SPA, `/api/v1` and `/sanctum/csrf-cookie`.
- Nginx serves `client/dist`; only `public/index.php` handles API/Sanctum via PHP-FPM.
- Trusted proxies empty or limited to real proxy IPs/CIDRs; wildcards/`/0` refused (fail-closed).
- HSTS reviewed before increasing max-age or adding includeSubDomains/preload (template does neither).
- CSP permits app inline style bindings; no unsafe script evaluation.
- Referrer-Policy `strict-origin` (required for Sanctum first-party classification).

### 4.6 Queue and scheduler configuration

- Cron installed as the application OS user on one designated scheduler host (`deploy/scheduler.cron.example`).
- `exam:expire-attempts` and `exam:dispatch-reminders` outputs and backlog reviewed, not just cron existence.
- If queued jobs are deployed, adapt `deploy/queue-worker.service.example` and align job timeout/retry_after.
- Heartbeat (`operations:scheduler:last_run`) within 120 s is invocation evidence only, not job success.

### 4.7 Storage permissions

- Application OS account writable on `storage/` and `bootstrap/cache/` only.
- Private recovery/backup/evidence files protected; never `chmod 777` or create a public SQL link.
- Log retention, permissions, rotation and disk alerts configured.

### 4.8 Logging and monitoring

- Protected structured logs with `X-Request-ID` correlation.
- No passwords, CSRF tokens, answers or keys in logs/screenshots/exports.
- `/api/v1/health` (liveness) and `/api/v1/ready` (DB readiness) are lightweight only; full CLI checks required for release.
- Alerting on errors, slow queries, lock contention, FPM saturation, scheduler backlog, disk/DB growth.

### 4.9 Backup schedule

- Trusted native backup via `exam:database-backup --actor=<id>` with SQL and signed manifest retained privately.
- Schedule and retention approved by the recovery owner; offsite transfer encrypted.
- Backup covers the documented InnoDB table scope; external assets and grants need a separate procedure.

### 4.10 Recovery procedures

- Restore only into an existing empty isolated schema `wu_examination_restore_*` via `exam:database-restore-isolated` with explicit isolation confirmation.
- `exam:verify-restored-database` after restore; retain exit code, signed summary, duration/volume, tamper-negative result.
- Restored target must stay disconnected from public workers/scheduler/mail.
- A failed import may leave a partial target; use a new empty target for the next drill.
- Preserve `APP_KEY` and signing secrets through any update/rollback.

### 4.11 Migration and rollback strategy

- No Batch 12 migrations; an updated Batch 11 DB reports nothing to migrate.
- Seed only an intentionally new installation's references, not an upgrade.
- Source/client rollback can retain the live DB and current academic records (same schema).
- Never `migrate:fresh`, `migrate:refresh`, `migrate:rollback` or `key:generate` to undo a source-only release.
- Rebuild autoload/config/route/event caches for the retained environment; restart real FPM/workers; serve matching built client.
- Rollback requires an approved no-active-exam maintenance window.

### 4.12 Initial administrator provisioning

- Create the first administrator via the hidden-prompt `exam:create-admin`; never invent a default password.
- Configure academic data and grants through authorized workflows.
- The readiness actor needs active global `backups.view` for `exam:verify-deployment`.

---

## 5. Capacity and disaster-recovery gates

### 5.1 Outstanding 500-candidate load test (not claimed as passed)

**Status**: PENDING. Local results exist for 50/100 authenticated reads only (`21 §21.4`); 500 was not and cannot be run on the local workstation/single MySQL instance.

**Staging test plan**

- Environment: production-equivalent CPU/RAM/MySQL 8.4, same application configuration, TLS, no dev tools, isolated database.
- Data: 500 synthetic candidate accounts, one examination, 30 questions, 60-minute window, attempt limit 1, 25% weight, 2 dp.
- Workload:
  - Ramp 0 → 250 concurrent clients over 10 minutes.
  - Sustain 250 concurrent for 30 minutes.
  - Autosave every 10 s per client, batched up to 50 answers (`PUT /answers`).
  - Submission burst: 100 candidates submit within 2 minutes at T+50 minutes.
  - Staff: 20 graders/monitors polling every 30 s (`/grading/attempts`, `/attempt-examinations`, `/attempts/{id}`).
  - Reports/export exercised by 5 officers during the window.
- Measurements: HTTP status distribution, P50/P95/P99 per endpoint, throughput, DB query counts, lock-wait time, FPM worker saturation, error rate, autosave acknowledgement latency.
- Failure thresholds: error rate < 1%; autosave P95 < 3 s; submission P95 < 5 s; zero 5xx; zero deadlocks; no lost acknowledged saves; no duplicate submissions.
- Recovery expectations: after an induced client/network failure, acknowledged answers survive reload; unacknowledged in-memory drafts may be lost (documented guarantee); no partial submission; retry is idempotent (`already_submitted`).
- Evidence to record: raw load output, DB slow-query log, FPM status, measured percentiles, date, environment spec, tester identity.

### 5.2 Offsite disaster-recovery verification (not claimed as passed)

**Status**: PENDING. Native backup and isolated restore passed on the local UAT database (`21 §21.5`); offsite encrypted retrieval and a full DR drill have not been run.

**Staging DR plan**

- Take a trusted native backup (`exam:database-backup --actor=<id>`) on a representative data volume; retain SQL + signed manifest privately.
- Transfer encrypted to the approved offsite target; verify retrieval and decryption.
- Restore into a new empty isolated schema `wu_examination_restore_<date>` via `exam:database-restore-isolated` with explicit isolation confirmation.
- Run `exam:verify-restored-database`; compare attempt 1 (`submitted` at `2026-12-08 14:07:16`), six grade revisions (including response 4 revision 1 `0.5000` → revision 2 `0.7500`), result version v1 published, and one non-revoked publication.
- Measure and record RTO (restore + verify duration) and RPO (backup age at failure).
- Verify `APP_KEY` and signing secrets preserved; confirm the restored target stays disconnected from public workers/scheduler/mail.
- Approve retention, encryption, key custody and retrieval ownership in the handover record.

---

## 6. Final decision

Verdicts use only evidence-supported statuses: `APPROVED`, `CONDITIONALLY APPROVED`, `PENDING`, `REJECTED`, `BLOCKED`.

| Area | Verdict | Basis |
| --- | --- | --- |
| Technical readiness | CONDITIONALLY APPROVED | Backend 218 passed / 1,951 assertions; frontend 144 passed / 30 files; type-check, lint and build exit 0; query-count and 50/100 read loads verified; AUD-10 to AUD-14 remain open as low backlog. |
| Security readiness | CONDITIONALLY APPROVED | Auth, RBAC (77 combinations), CSRF (419), IDOR/scope, injection and answer-key gating verified; AUD-14 (per-IP forgot-password limit) and `X-Powered-By` suppression open. |
| Functional acceptance | CONDITIONALLY APPROVED | 34 of 38 FRs verified, 3 partially, 1 defective-then-resolved; real-browser UAT covers the full lifecycle; `FR_ACCEPTANCE.csv` rows still `NOT EXECUTED` with no reviewer/date. |
| Accessibility acceptance | PENDING | Keyboard/focus/Escape/focus-restoration verified; no screen-reader, axe, zoom/reflow or contrast evidence. |
| Infrastructure readiness | PENDING | No production host, TLS, scheduler, queue, mail or monitoring verified; `exam:verify-deployment --production` has 8 failures. |
| University stakeholder acceptance | PENDING | No signature or approval recorded for any of the 8 roles; `GO_LIVE_STATUS.json` external blockers remain `NOT_EXECUTED_OR_NOT_APPROVED`. |
| Overall production authorization | NOT APPROVED / BLOCKED | Mandatory gates G-01 to G-08, G-10 to G-15 remain open; 500-candidate load and offsite DR not executed; stakeholder sign-off not recorded. |

**The system is not declared production-ready.** It remains **CONDITIONALLY READY FOR PRODUCTION** pending the open gates above. The backend and data model are sound; the remaining work is institutional (hosting, TLS, capacity, accessibility tooling, offsite recovery, stakeholder sign-off) and a small low-severity hardening backlog (AUD-10 to AUD-14).

---

## 7. Sign-off (to be completed by the responsible parties — not fabricated)

| Role | Name | Signature / identity | Date |
| --- | --- | --- | --- |
| System Administrator | | | |
| Registrar / Examination Officer | | | |
| Dean | | | |
| Department Head | | | |
| Examination Officer | | | |
| Instructor representative | | | |
| Grader/Verifier representative | | | |
| Student representative | | | |
| Security reviewer | | | |
| Infrastructure/DevOps owner | | | |
| Recovery owner | | | |

---

## 8. References

- `docs/20-comprehensive-end-to-end-audit.md` (§§19–21)
- `docs/21-real-browser-uat-results.md`
- `docs/UAT_ENVIRONMENT.md`
- `docs/BATCH12_DEPLOYMENT.md`
- `docs/BATCH12_OPERATIONS.md`
- `docs/BATCH12_ACCEPTANCE.md`
- `GO_LIVE_STATUS.json`
- `FR_ACCEPTANCE.csv`, `NFR_ACCEPTANCE.csv`
- `combined/server/docs/batch12_evidence/production-readiness.json`