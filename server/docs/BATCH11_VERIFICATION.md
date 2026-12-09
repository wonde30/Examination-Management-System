# Batch 11 validation record

Executed on 27 October 2026 against synthetic isolated QA records and MySQL schemas. This is measured engineering evidence, not a university UAT signature or production capacity claim. The baseline is the delivered Batch 10 ZIP, SHA256 `a4caf59af3072371b8014225b7826d8190c5b29cb812ca96c7bfe40190a53381`.

| Check | Observed result |
| --- | --- |
| Backend regression | 190 tests, 1,648 assertions passed; all 182 Batch 10 tests retained. |
| Frontend regression | 94 tests in 21 files passed; all 73 Batch 10 tests retained. |
| Source compatibility | All 72 migration files and four Composer/npm manifests/locks byte-identical to Batch 10; no baseline source removed. |
| Fresh installation | MySQL migrations, reference seeding and exam:verify passed. |
| Populated Batch 10 upgrade | All 73 table fingerprints, 514 fixture rows and APP_KEY preserved; nothing to migrate; repeat source application a no-op. |
| API routes | 160 route entries, three additive scoped discovery/context endpoints. |
| Live browser | 13 real HTTP workflow checks passed, zero uncaught page errors and zero student private endpoint requests. |
| Database checks | One stable result identity, four retained result versions/review history, one final active publication, four essay grade revisions, no revoked-session draft persisted, revocation audited. |
| Shipped read-only smoke | Closed script without automatic key disclosure; results-only reader without script/publish; student publication without editors; student staff route denied; mobile containment. |
| Client checks | ESLint, Prettier check, strict vue-tsc and Vite production build passed. |
| PHP formatting | Pint test passed for all new/modified delivery/grading/result PHP files. |
| Dependency audits | Composer/npm reported no known advisories at execution time; no dependency changes. |
| Source updater | Ten checks passed: dry run, exact patch bytes, actual environment preservation, idempotence, customized baseline/router/migration/lock refusal, symlink refusal and CRLF acceptance. |

Environment: PHP 8.4.27, MySQL Community Server 8.4.13, Node 24.22.1, npm 11.9.0, locked Laravel 13.38.0/Sanctum 4.3.3 and Chrome for Testing 156.0.8078.47 through the existing Playwright tooling. Runtime/browser binaries, vendor, node_modules, actual environments, private QA fixtures, SQL and internal screenshots are not bundled.

## What the checks establish

Eight new backend regressions cover independent global/unit grading/result/identity/key/action scopes, result-only discovery without script/monitoring/authoring rights, unsupported/unbounded list queries, student/default ICT denial, closed-only discovery, key non-disclosure, calculator/manual-grader review exclusion, stale published input behavior and older-active revocation after a newer draft. Bulk metadata query count is compared for one versus twenty rows. The grouped latest-grade check is bounded to at most eight queries for the five-question fixture while preserving exact pinned totals/currentness. Earlier suites retain the full mathematical, independent-review, transaction rollback, publication replacement, session/auth/CSRF, academic/answer integrity and recovery regressions.

Twenty-one new frontend checks cover exact decimal strings/bounds, immutable attempt/question/revision identities, correction reasons, confirmation before writes, read-only action hints, stale drafts, uncertain outcome pause, authorization clearance, stable student result IDs, replacement/removal and late response disposal. They also cover bounded paginated reads, automatic refresh clearance and a real router guard allowing mandatory login/forbidden navigation through a dirty busy marking editor. Isolated component tests mock HTTP; the separate live browser workflows below use the real running API.

The real HTTP browser run exercised all five frozen answer types and explicit pinned-key disclosure. It recorded manual matching, short-answer and essay grades, verified automatic retry preserved all grade IDs, blocked an over-mark, generated an actual 409 between two marker contexts, retained the stale draft and required explicit reload before a successful append-only correction. It calculated/submitted, refused self-review, retained request-changes history, created a new version, approved independently and published through a separate capability holder. A results-only direct-grant actor reached its workspace without dashboard/script/identity access.

Student publication reads used stable results.id, excluded scripts/feedback/reviews/inputs/staff hints and denied another student. A post-publication correction left the old totals visible until a freshly reviewed replacement was published. Reasoned revocation removed it without resurrecting an older publication or allowing the same version to republish. A second real conflict on result status retained reviewer comments and disabled retry until explicit reload. A new fourth version was reviewed/published. Session logout then rejected a dirty marking correction with 401 and navigated to login without an unsaved-draft blocker. Grading/result screens were checked at 390px; answers, feedback and review comments containing HTML-like text remained escaped. Internal grading/publication screenshots were visually inspected and are not deliverables.

The database check verified one stable result identity, four retained versions, review history, one final active publication, four append-only essay grades, a revocation audit event and no feedback from the revoked-session draft. No application request responses were intercepted or replaced in the live browser run.

The populated upgrade booted exact Batch 10 source, then created an academic chain, hashed accounts/auth_version, direct scoped grant, deliberately revoked role grant, pinned paper, eligibility, closed attempt and response, append-only grade correction, two result versions and their exact input references, independent approval, revoked publication, audit and backup history. Every table’s full sorted-row fingerprint/count and APP_KEY hash was compared before/after source update and migration check. All 73 tables and 514 synthetic rows were identical. No reseeding/reset occurred after update. Migration reported nothing to migrate and repeat application installed zero files.

QA fixture setup initially needed an object-to-array conversion when calling a service directly. The browser assertion for the existing automatic-grading counter was corrected to count preserved objective grades separately from manual questions; all five grade IDs were then checked as unchanged. The screen wording was clarified accordingly. The final full checks above passed. No migrations or dependency locks changed.

## Reproduce safely

From client: `npm ci`, `npm run lint`, `npm run format:check`, `npm test`, `npm run build`. QA used `npm test -- --testTimeout=60000` to tolerate shared-runner scheduling; the final suite completed in about four seconds. This option changes neither the shipped test configuration nor application timing. From server: `composer install`, `php artisan exam:verify`, then `php artisan test` only against the dedicated guarded wu_examination_test database after reviewing its environment. Never target operational records with test/reset commands.

For optional shipped read-only smoke, provision Playwright Chromium or QA_BROWSER_EXECUTABLE; start the real API/SPA. Set QA_GRADER_EMAIL/PASSWORD, QA_RESULTS_EMAIL/PASSWORD and QA_STUDENT_EMAIL/PASSWORD in the shell. The grader needs grading.view for a closed QA_ATTEMPT_ID; the results-only reader needs results.view for QA_RESULT_VERSION_ID without grading.view/results.publish; the student must own an actively published stable QA_STUDENT_RESULT_ID and have student_results.view SELF. Optionally set QA_CLIENT_ORIGIN (default http://localhost:5173). Run `node scripts/grading-smoke.mjs`. It logs in and reads; it does not mark, calculate, review, publish or revoke. No credentials belong in source control.

Limits: Linux/Chromium was exercised, not every Windows/browser/network combination or arbitrary customized installation. These checks are not WCAG, campus load/capacity, TLS, offsite disaster-recovery or university UAT certification. Private unsaved form drafts are memory-only. Publication availability is rechecked on requests/visible-tab refresh, not instantly pushed to every open browser. Original server deadline/scheduler requirements remain. Batch 12 is still required for whole-system FR/NFR acceptance, deployment and operational verification. No university pass threshold, extra-time, retake aggregate or production outcome is invented.
