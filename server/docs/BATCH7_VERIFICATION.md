# Batch 7 observed verification
Executed 27 October 2026 against the saved, delivered Batch 6 archive, using isolated synthetic databases and accounts. Private environments, credentials, SQL backups, temporary files and browser screenshots are excluded from this package.

| Check | Observed result |
|---|---|
| Backend regression and features | 165 tests, 1341 assertions passed; all 149 Batch 6 tests retained |
| Frontend unit/component | 22 tests across 4 files passed |
| Type/lint/format/build | Vue strict TypeScript, ESLint, Prettier, Vite production build and PHP Pint passed |
| Schema compatibility | All 72 migration files unchanged; 72 application tables plus ledger; zero new migration |
| Dependency compatibility | Both Composer and npm manifests/locks byte-identical to delivered Batch 6; no new package |
| API surface | 156 API entries; one new read-only verification route; existing version/envelope retained |
| Fresh startup | MySQL migration/seed/verification completed |
| Populated Batch 6 upgrade | 64 table fingerprints preserved, including nonempty direct grants and backup history; passwords, APP_KEY, auth_version=7, audit history and deliberate prior role-grant revocation preserved |
| Actual legacy backup | Created with the Batch 6 service before update, then restored by Batch 7 with Not checked status, never falsely marked verified |
| New native recovery | Actual mysqldump/import; signed verification covered all 73 snapshot tables and 528 snapshot rows |
| Recovery negative drills | Changed row, FK orphan, tampered SQL, modified/missing new manifest, missing executable and mutex contention detected/refused |
| Failed recheck | Old passing evidence replaced with Unavailable; later valid recheck passed |
| Cleanup | No newly leaked sensitive option/verification temporary files after handled native failures |
| Deployment checks | Local prerequisites passed; insecure local settings refused by production mode |
| Real browser, fresh and upgraded API | Cookie login/logout, report CSV/XLSX/PDF downloads, hidden privileged student links, forbidden direct route, recovery page and 390px no-overflow checks passed; no uncaught JS errors |
| Shipped recovery browser smoke | Executed successfully against real API and signed proof |
| Source updater | Both server/client updates checked together; dry run, exact bytes, idempotence, real environment preservation, unchanged-file/lock/migration conflict refusal, CRLF, symlinks and frontend-conflict prevention of backend mutation tested |
| Dependency audits | Composer/npm reported no known advisories at validation time |

Validation used PHP 8.4.23, MySQL 8.4.6, Node 24.22.1/npm 11.9, and Chrome for Testing 131.0.6778.204. The browser is an available QA runtime, not a recommendation to deploy an old browser. No browser/native MySQL/PHP binaries are bundled. Existing package versions are preserved in the locks.

New tests cover all eight proposal-role outcomes at the recovery boundary, role/direct-permission separation, safe recovery metadata, signature/key-rotation refusal, path safety, ordered row digests, cleanup/mutex release, empty dumps, unsafe targets, process stderr/timeout/spawn failures, production configuration rejection and missing command IDs. An API guest without a JSON Accept header now receives JSON 401 instead of a missing-login-route 500. Recovery UI tests cover true counts, legacy evidence, retries, stale responses and unavailable rechecks without invented counts. The source updater independently checks untouched baseline files as well as changed-file hashes.

Test file storage is isolated per test. Database transactions alone do not roll back filesystem evidence, so tests do not inspect or delete an operator's real backup directory.

These results are representative regression/security/recovery checks, not exhaustive capability combinations, a load/penetration/accessibility audit, production SLA/RTO/RPO certification or university UAT. The current Vue application still lacks academic authoring, examination taking, grading/review and student-result workflow screens. New verified backups cover application tables; external server objects, offsite encryption/retention and production cutover remain outside this release. Read BATCH7_RECOVERY.md and BATCH7_DEPLOYMENT.md before use.
