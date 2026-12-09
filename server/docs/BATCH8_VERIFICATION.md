# Batch 8 validation record

Executed on 27 October 2026 using synthetic isolated QA records, not real university data. The complete source is based on the saved delivered Batch 7 ZIP with SHA256 `0d85a499458ae0a8fcfc83b3ac2ad8dcc32e77536f16bae1977207a21588a149`.

| Check | Observed result |
| --- | --- |
| Backend regression suite | 170 tests, 1,373 assertions passed; all 165 previous tests retained. |
| Frontend tests | 37 tests in 9 files passed; all 22 previous tests retained. |
| Source compatibility | 72 migration files and four dependency manifests/locks byte-identical to Batch 7; no baseline source removed. |
| Fresh MySQL installation | All migrations and reference seeders completed; `exam:verify` passed. |
| Populated Batch 7 upgrade | All 73 database-table row counts and fingerprints preserved, including migration ledger; 468 synthetic seeded/operational rows in this fixture. APP_KEY preserved. |
| HTTP route inventory | 156 API route entries, unchanged from Batch 7. |
| Browser workflow | All 14 academic resources, account/role operations, all 5 question types, revision/key/archive paths, student restrictions and 390px layouts passed; no uncaught page errors. |
| Shipped live smoke | All 19 workspace/resource routes checked; student account/question routes denied; no uncaught errors. |
| TypeScript and build | Strict vue-tsc and Vite production build passed. |
| Lint/format | ESLint, Prettier check and PHP Pint passed. |
| Dependency audit | No known Composer or npm advisories reported by the execution-time audits. |
| Source updater | Dry run, exact installed bytes, preservation of both actual environments, idempotence, CRLF handling, symlink rejection and customized source/lock/migration refusal passed. |

Environment: PHP 8.4.27, MySQL Community Server 8.4.13, Node 24.22.1, npm 11.9.0, locked Laravel framework 13.38.0 / Sanctum 4.3.3 and the unchanged npm lock. Live browser execution used Chrome for Testing 156.0.8078.47 through the existing Playwright development package. The Playwright CDN’s default browser archive failed to download; the official stable Chrome for Testing binary was used through the supported executable-path override. No browser/runtime binary is bundled.

New backend regressions check separate view/manage/key scopes, direct unit grants without global write escalation, label confidentiality, profile primary keys and archived question actions, and historical version numbers whose row IDs are out of order. Existing tests continue to cover authentication, CSRF/session lifecycle, other actor scopes, transaction rollback, exam delivery/grading/publication, exports and recovery. New frontend tests cover immutable edit payloads, boolean false, matching ID-to-position mapping, type-specific payloads, complete answer keys, selector pagination/permission failure, scoped record action rendering, retry states, draft retention on conflicts and escaped previews.

The browser used real credentialed API requests, including actual create/delete/archive writes in an isolated schema. It verified duplicate enrollment and stale question revisions return 409 while retaining the draft; answer-key reveal/hide and historical version selection; profile creation followed by instructor role assignment; self-only student profile reading; direct account/question page denial; and responsive table containment. No request interception or mock API was used for these live checks. Screenshots were inspected internally and are not included as deliverables.

The populated upgrade fixture included an academic chain, hashed user credentials, auth_version, a direct unit grant and its normalized unit row, a deliberately removed role permission, a question version with false key, audit history and backup history. The updater ran against unmodified Batch 7 source; migrations reported nothing to migrate afterward. The test compared every table’s full sorted rows before and after, not only schema names. No reseeding was needed.

Reproduction: run `php artisan test` only against the guarded dedicated `wu_examination_test` schema; run `npm ci`, `npm run lint`, `npm run format:check`, `npm test` and `npm run build` in client. For the optional read-only browser smoke, start both applications and set QA_ADMIN_EMAIL, QA_ADMIN_PASSWORD, QA_STUDENT_EMAIL and QA_STUDENT_PASSWORD for isolated authorized accounts; provision Playwright Chromium or set QA_BROWSER_EXECUTABLE, then run `node scripts/academic-smoke.mjs`. No production credentials, sample default account or SQL data dump is shipped.

Limits: execution covers Linux and one Chromium browser, not every OS/browser or arbitrary local customization. The test names, fixture rows and row counts are QA evidence, not university operations. Passing functional checks does not certify WCAG conformance, campus load/capacity, TLS/firewall configuration, offsite disaster recovery or university acceptance. Examination setup/review/eligibility, timed examination/monitoring and grading/result Vue workflows remain Batches 9–11, with final system acceptance/deployment in Batch 12. See BATCH8_WORKFLOWS.md for the exact implemented screen boundary.
