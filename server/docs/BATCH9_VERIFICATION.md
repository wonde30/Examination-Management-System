# Batch 9 validation record

Executed on 27 October 2026 against synthetic isolated QA schemas and accounts. No operational university records, approved grading policy, capacity result or acceptance signature is invented. Baseline is the delivered Batch 8 ZIP with SHA256 `e203cb7af22e4c993f4315539c58dabb0427f428e8f974dbd6157b5b278faffc`.

| Check | Observed result |
| --- | --- |
| Backend regression | 176 tests, 1,442 assertions passed; all 170 previous tests retained. |
| Frontend tests | 51 tests in 13 files passed; all 37 previous tests retained. |
| Schema/dependencies | All 72 migration files and all four Composer/npm manifests/locks byte-identical to Batch 8. No source file from the baseline removed. |
| Fresh installation | MySQL 8.4 migrations and reference seeding completed; `exam:verify` passed. |
| Populated Batch 8 upgrade | All 73 database-table row counts and full sorted-row fingerprints preserved, including ledger; 477 synthetic seeded/operational rows in this fixture; APP_KEY preserved. |
| API routes | 156 route entries, unchanged. |
| Live browser | 12 workflow checks passed through actual cookie-authenticated API requests; no uncaught JavaScript page errors. |
| Shipped read-only smoke | Admin pages checked, metadata-only paper requests = 0, four student preparation routes denied; no uncaught errors. |
| Client checks | ESLint, Prettier, strict vue-tsc and Vite production build passed. |
| PHP formatting | Pint check passed. |
| Audit | No known Composer or npm advisories reported at execution time. |
| Updater | Dry run, exact installed bytes, environment preservation, repeat no-op, CRLF, symlink rejection and customization refusal passed. |

Environment: PHP 8.4.27, MySQL Community Server 8.4.13, Node 24.22.1, npm 11.9.0, locked Laravel 13.38.0 / Sanctum 4.3.3, and Chrome for Testing 156.0.8078.47 through the existing Playwright tooling. Runtime/browser binaries, vendor, node_modules, real environments, SQL dumps and internal screenshots are not bundled. The QA dependency install initially needed reconciliation; the successful run discovered all locked packages. A fresh native temporary MySQL data directory resolved the initial QA DDL setup failure. Neither correction changed application dependencies or migrations.

New backend checks cover metadata/mutation paper visibility, separate global read and unit manage/release grants, creator/editor independence, attempt-protected actions and eligibility, all eight actor defaults, and search scope. Earlier suites retain authentication/session/CSRF, academic integrity, immutable questions/papers, attempt delivery, grading/results, exports, recovery, rollback and regression coverage.

New frontend checks cover workstation-independent EAT/UTC conversion and invalid dates, verbatim/null/microsecond tokens, restricted instructions, pinned question row IDs versus version numbers, duplicate logical questions, exact decimal totals, mark limits, stale draft retention, protected component mounting, all-required/global route checks, mandatory security redirects, and stripping stored band IDs when preparing the next grading-scale version. The live browser found and verified that scale-version payload correction.

Live workflow evidence: a global administrator created an examination type, two immutable scale versions and operational rules. An assigned instructor created a draft, selected a historical question version, composed exact decimal marks and received a real 409 conflict while retaining the unsaved composition. Eligibility was decided against the matching enrollment. A unit reviewer read the paper without edit rights and requested changes. The author cloned a new draft preserving exact bindings and resubmitted; another independent approval was recorded. A release administrator scheduled, published, unpublished and republished the paper; a separate unused draft was cancelled through confirmation. Metadata-only and student boundaries, 390px containment, escaped instructions, and a revoked session clearing a dirty draft to login without a blocking discard prompt were verified. No request interception/mock API was used in these browser workflows.

The upgrade fixture used exact Batch 8 source and included academic facts, hashed credentials/auth_version, a direct scoped grant and normalized scope row, a deliberately revoked role permission, examination/question bindings, eligibility, a recorded attempt and response, historical audit rows and backup history. Every table’s row count and hash was compared before/after the source updater and migration check. The post-update migration run reported nothing to migrate. No reseeding or database reset was used for the upgrade.

Reproduce client checks with `npm ci`, `npm run lint`, `npm run format:check`, `npm test` and `npm run build`. Run `php artisan test` in server only against the guarded dedicated `wu_examination_test` schema and reviewed test environment. For optional read-only browser verification, provision Playwright Chromium or set QA_BROWSER_EXECUTABLE; start both apps and set QA_ADMIN_EMAIL/PASSWORD, QA_METADATA_EMAIL/PASSWORD, QA_STUDENT_EMAIL/PASSWORD and QA_EXAMINATION_ID. Use a metadata-only account whose view scope includes that examination. Run `node scripts/examination-smoke.mjs`. Existing earlier smoke scripts remain included.

Limits: tests ran on Linux/Chromium, not every browser/OS or arbitrary customized deployment. Functional checks and accessibility patterns are not WCAG certification, production load/campus-network proof, TLS/offsite-disaster-recovery certification or university UAT. This batch supplies examination preparation/review/release screens; timed student examination and staff monitoring Vue screens remain Batch 10, grading/results Vue screens Batch 11, and whole-system acceptance/deployment Batch 12. Existing backend APIs and Batch 7 recovery remain included. Follow BATCH9_WORKFLOWS.md for the exact screen boundary.
