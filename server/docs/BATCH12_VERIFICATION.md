> Original-release verification record. The corrected revision is documented in REVIEW_REPORT.md at the package root and docs/batch12_review_evidence. Earlier counts below remain historical.
>
> **Current verified regression baseline (2027-01-15, post Phase-01B cleanup):** backend **218 tests /
> 1951 assertions** (Unit 5/13, Feature 213/1938, exit 0); frontend **144 tests in 30 files**, type-check
> and production build exit 0; **73 migrations**, **164 routes**, **72-table** schema manifest. The
> Phase-01B question-pool feature was removed; the pool-specific regression rows in this table no longer
> apply.

# Batch 12 verification record

Executed 28 October 2026 with synthetic isolated data. Baseline: delivered Batch 11 ZIP SHA256 `bf2ef72aae186b34e812875d88bfd163022b5487495a0463ca8416b00e520ac6`. Tests below ran against the combined candidate in separate isolated regression/workflow/operations/HTTPS runs. No public university deployment or UAT signature is claimed.

| Check | Observed result |
| --- | --- |
| Backend regression | 197 tests, 1,738 assertions passed; all 190 Batch 11 tests retained. |
| Frontend regression | 97 tests in 22 files passed; all 94 Batch 11 tests retained. |
| Compatibility | All 72 migration files and four Composer/npm manifests/locks byte-identical to Batch 11; no baseline source removed. |
| Stack | Required Laravel13/Sanctum/PDO MySQL/Vue3/TS/Vite/Router/Pinia/Axios/Tailwind4+Vite/Lucide/tooling present; exact locked/observed versions in STACK_VERIFICATION.json. No new package. |
| Fresh schema/reference setup | MySQL migrations, seed and exam:verify passed with no operational university records. |
| API inventory | 160 API route entries, unchanged. Audit UI reuses existing authorized endpoints. |
| PHP/client quality | All application PHP syntax checks, changed-file Pint test, Composer platform requirements, ESLint, Prettier, strict type check and Vite build passed. |
| Audit | Composer/npm reported no known advisories at execution time. |
| Real HTTP workflow | 13 checks passed: grading/conflicts/independent review/publication/replacement/revocation/private student results/session loss; zero uncaught page errors or student private-endpoint requests. |
| Real local HTTPS built SPA | 8 deployment checks passed with cached production config/routes/events; zero uncaught page errors. Local self-signed certificate exception only, not public certificate trust. |
| Readiness | All 40 configuration/runtime/schema/scheduler-invocation checks passed in production mode against the local production-style setup. |
| Write probe | 20 clients × 5 saves = 100 acknowledged saves, zero errors; all 20 final answers/save_revision=5 verified in MySQL. |
| Probe latency | p50 769.43ms; p95 1029.45ms; p99 1074.86ms; max 1181.47ms. No approved latency target. |
| Scheduler | Actual schedule:run closed a disconnected due attempt and stored its invocation heartbeat (527.51ms observed). |
| Native recovery | Backup 1006.22ms; isolated restore plus verification 4133.65ms; 73 tables, 1642 snapshot rows; signed row/schema proof passed, then failed after a deliberate restored-row change. |
| Populated Batch 11 upgrade | All 73 table fingerprints, 514 fixture rows and APP_KEY preserved; no migration/reseed after update; repeat install no-op. |
| Source rollback | 677 exact baseline source files restored; old source booted/verified; all table fingerprints/APP_KEY preserved; Batch 12 reapplied. |
| Guarded updater | Ten checks passed: dry run, exact patch bytes, real-env preservation, repeat no-op, customized source/migrations/locks refusal, symlink refusal and CRLF acceptance. |
| Requirement/actor registers | 38 original FR statements retained verbatim with manual cases; 14 candidate NFR rows; 856 initial actor/permission pairs. Institutional acceptance/policy remains pending. |

Environment: PHP 8.4.27, MySQL Community Server 8.4.13, Node 24.22.1, npm 11.9.0, locked Laravel v13.38.0 / Sanctum v4.3.3, Chrome for Testing 156.0.8078.47. PHP's built-in HTTP server used four workers for the bounded local probe, with MySQL on the same isolated host. This is not a Nginx/PHP-FPM production capacity measurement. Nginx is not installed here: its template still requires nginx -t and real host execution. The local HTTPS proxy served the actual built SPA and forwarded real API requests under explicit proxy trust. Certificate validation was bypassed only for the isolated localhost self-signed fixture; public DNS/chain/hostname/renewal remains unverified.

## Findings fixed and checked

Proxy trust is explicit IP/CIDR configuration with no wildcard/REMOTE_ADDR/zero-prefix trust and no forwarded Host/Prefix trust. Invalid lists fail closed; configuration readiness reports them. New checks cover valid key material, encrypted sessions, Laravel/Sanctum web guard, stateful origins, cookie-domain coverage, validated MySQL family and a recent scheduler-invocation heartbeat. Heartbeat does not prove every scheduled job succeeded.

Report discovery now applies permission/content intersections and pagination inside SQL, rather than plucking every authorized examination ID first. Its boundary/query test uses 31 records with a two-row page. Audit history adds scoped list/detail using the existing audit.view API; no audit editing or broader access is introduced. Unit tests cover escaping, authorization clearance and late responses.

The HTTPS test caught duplicate edge/application security headers and a no-referrer document policy that broke Sanctum's first-party classification on same-origin GETs. The edge template now emits each security header once and uses strict-origin: origin-only Referer is available without disclosing the path. Actual login, authenticated deep-link reload, secure cookies, invalid CSRF, CORS denial, logout and protected routes then passed. No test adds a bearer token or weakens the backend session boundary.

The first operational fixture used a deadline earlier than its attempt start and correctly hit a database CHECK. That setup was corrected to a current, valid due deadline; QA stages now explicitly fail on exceptions. Only the subsequent passing signed recovery/tamper results are recorded above. A failed TLS run left cached QA configuration behind; the isolated harness now removes its own generated caches before a fresh schema run. These fixture corrections do not add deployment secrets or migrations to the package.

## Evidence and limits

Earlier 190 tests and the full grading browser journey remain; new release tests cover proxy spoofing, fail-closed lists, key/session/origin/domain settings, heartbeat freshness, bounded discovery, safe health data and all eight actors' identity/permission contracts. Frontend tests retain every earlier suite and add audit safety. Native operations verified final probe answers, disconnected expiry, actual backup/import, signed integrity and tamper-negative proof. The upgrade fixture retains academic facts, hashes/auth_version, scoped/revoked grants, pinned paper/attempt/response, append-only correction, exact result inputs, independent review, revoked publication, audit and backup history.

The probe authenticates concurrent disposable clients and sends five immediate serialized essay saves per client; login contention can affect save latency. It is a short local burst, not a ramp/soak or representative campus mixed workload. Its passed flag means acknowledgements/correctness, not satisfaction of an approved capacity SLA. Native recovery measures a small synthetic snapshot, not approved RPO/RTO, offsite recovery or production volume.

BATCH12_ACCEPTANCE.md, FR_ACCEPTANCE.csv and NFR_ACCEPTANCE.csv separate observed tests from human acceptance. GO_LIVE_STATUS.json remains NOT_APPROVED until the actual hosting/TLS, capacity, recovery, accessibility/device, university UAT/policy and operations gates have recorded evidence/approvers. No future implementation batch is invented; these are real deployment/acceptance responsibilities.

## Reproduction

From client: npm ci; npm run lint; npm run format:check; npm test; npm run build; npm audit. QA used npm test -- --testTimeout=60000 to tolerate shared-runner scheduling; the suite completed in about four seconds. From server: composer install, composer check-platform-reqs, php scripts/lint.php, php artisan test against the guarded dedicated test DB only, php artisan exam:verify, and composer audit. Run tests in a separate QA checkout without cached production configuration.

Use the documented existing module smokes for isolated scenario accounts. scripts/deployment-smoke.mjs requires QA_CLIENT_ORIGIN (HTTPS single origin), QA_ADMIN_EMAIL/PASSWORD, QA_STUDENT_EMAIL/PASSWORD and optional QA_BROWSER_EXECUTABLE. It reads/logs in/out and inspects audit metadata, never marks/publishes. Public-host certificate checks are enabled; the internal localhost exception is not a production approval.

scripts/answer-load-probe.mjs requires QA_WRITE_PROBE_CONFIRM=isolated-synthetic-data, QA_LOAD_FIXTURE_JSON and optional QA_PROBE_ITERATIONS (1–10). The private JSON shape is {"origin":"https://your-approved-staging-origin","accounts":[{"email":"qa-01@example.test","password":"FROM_PRIVATE_FIXTURE","attempt_id":1,"question_id":1}]}. IDs in this example are placeholders: use actual newly owned unanswered essay attempts from your disposable staging setup. Maximum 25 clients; never supply operational accounts. The probe refuses existing nonzero answer revisions and does not auto-rebase or submit attempts. Its output contains aggregates/client indexes, not credentials/answers. Native recovery reproduction remains the guarded console sequence in BATCH7_RECOVERY.md, with an isolated empty target and actual signed verification.

Runtime binaries, vendor/node_modules/dist, actual environments, private fixtures, SQL and internal browser screenshots are excluded. Safe evidence is under docs/batch12_evidence, and SHA256SUMS.txt validates the delivered source/guides. This is the completed engineering handoff, with its practical acceptance limits recorded rather than concealed.
