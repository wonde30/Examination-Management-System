# Batch 10 validation record

Executed on 27 October 2026 with synthetic isolated QA accounts and MySQL schemas. This is observed engineering evidence, not a university acceptance signature or a production capacity claim. Baseline is the delivered Batch 9 ZIP, SHA256 `46ed73afa562e5274490dab28527558b43ef798c99796afe2d34ed6f5d3f4129`.

| Check | Observed result |
| --- | --- |
| Backend suite | 182 tests, 1,509 assertions passed; all 176 Batch 9 tests retained. |
| Frontend suite | 73 tests in 15 files passed; all 51 Batch 9 tests retained. |
| Source compatibility | All 72 migration files and four Composer/npm manifests/locks byte-identical; no baseline source removed. |
| Fresh installation | MySQL migrations/reference seeding and exam:verify passed. |
| Populated Batch 9 upgrade | All 73 tables, 477 fixture rows and full sorted-row fingerprints preserved; APP_KEY preserved; nothing to migrate. |
| Routes | 157 API route entries; one additive monitoring discovery route. |
| Live browser | 11 real cookie-authenticated workflow checks passed; zero uncaught page errors and zero student bank/key requests. |
| Raw data verification | Final unsaved essay flushed before submission; exact whitespace preserved; unsent late/revoked drafts absent; submitted/auto_submitted/voided states confirmed. |
| Shipped smoke | Owned closed receipt without paper; student monitoring denied; staff participation without answer controls; 390px containment. |
| Client checks | ESLint, Prettier check, strict vue-tsc and Vite build passed. |
| PHP formatting | Pint check passed for the new/modified delivery PHP files. |
| Audit | No Composer/npm advisories reported at execution time; dependency locks unchanged. |
| Source updater | Ten guarded source checks passed, including dry run, exact bytes, env preservation, no-op repeat, customized source refusal, symlink refusal and CRLF handling. |

Environment: PHP 8.4.27, MySQL Community Server 8.4.13, Node 24.22.1, npm 11.9.0, locked Laravel 13.38.0/Sanctum 4.3.3 and Chrome for Testing 156.0.8078.47 through the existing Playwright tooling. Runtime/browser binaries, vendor, node_modules, private environments/fixtures, SQL and internal screenshots are excluded from delivery.

New backend checks cover attempts.view-only discovery, independent global/unit/assigned identity and void boundaries, another student and default ICT denial, batched public receipt equivalence with a four-query bound, schedule count/resume preservation, expiry/terminal/graded legacy void hints and unchanged student receipt privacy. All earlier security, auth, integrity, grading, publication and recovery regression tests remain.

Frontend checks cover serialized concurrent edits, immutable uncertain-save replay, 50-answer and encoded-byte chunking, acknowledgement validation, booleans/whitespace, both explicit conflict choices, monotonic deadlines, Retry-After, final flush ordering, submission failure/uncertainty, CSRF recovery, auth clearance and lifecycle disposal. Component checks exercise five-type controls; access checks exercise SELF routes and authorized first landing.

The real HTTP browser journey used all five types, reload/resume, offline/reconnect, two independent contexts producing an actual 409 and both resolution choices, final acknowledgement before empty-body submit, cross-student denial, real short-duration expiry without late unsent text, a direct-grant monitor without dashboard/examination-authoring/student-identity rights, an instructor without void rights, audited administrator void, mobile containment, explicit second allocation and session revocation clearing live private data. No request mocking/interception supplied application responses. The internal screenshots were visually inspected; they are not deliverables.

The upgrade fixture booted exact Batch 9 source with an academic chain, password hashes/auth_version, direct scoped grant, deliberately revoked role grant, pinned examination questions, eligibility, attempt, saved response, audit and backup history. Every table’s complete sorted-row hash and count was compared before/after the guarded source update. No reset or reseed occurred after update. APP_KEY remained unchanged. The migration check reported nothing to migrate, and repeat application was a no-op.

## Reproduce

From client: `npm ci`, `npm run lint`, `npm run format:check`, `npm test`, `npm run build`. From server: `composer install`, `php artisan exam:verify` and `php artisan test` only against the dedicated guarded wu_examination_test schema after inspecting test environment. Never point test/reset commands at operational data.

Optional shipped read-only smoke: provision Playwright Chromium or QA_BROWSER_EXECUTABLE; start the API/SPA; set QA_STUDENT_EMAIL/PASSWORD, QA_MONITOR_EMAIL/PASSWORD, QA_CLOSED_ATTEMPT_ID and QA_EXAMINATION_ID in your shell. The student must own that closed attempt and have delivery.view SELF; the monitor must have attempts.view scope for that exam. Optionally set QA_CLIENT_ORIGIN (default http://localhost:5173). Run `node scripts/delivery-smoke.mjs`. It logs in and reads data; it does not allocate, answer, submit or void an attempt. Use synthetic QA credentials and never commit them.

During QA, an added graded-attempt fixture initially lacked its required submitted_at timestamp; the fixture was corrected before the successful regression run. A frontend rerun encountered a runner timeout during overlapping validation; the final test run was executed separately with a 60-second runner timeout and completed in 4.83 seconds. Application tests and dependency configuration were unchanged. Neither correction changed the dependency locks or application schema.

Limits: Linux/Chromium was tested, not all browsers/operating systems or arbitrary customized deployments. These checks are not WCAG certification, campus-network/load certification, TLS/offsite recovery certification or university UAT. Unacknowledged browser drafts are memory-only and can be lost on reload/device failure. Keep the existing expiry scheduler running. Batch 11 remains grading/results Vue screens; Batch 12 remains whole-system acceptance/deployment verification. No university grading, extra-time, attempt-refund or aggregate-result policy is invented.
