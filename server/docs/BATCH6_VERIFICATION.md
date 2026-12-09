# Batch 6 observed verification
Executed 27 October 2026 against the delivered Batch 5 archive and isolated MySQL schemas. Test credentials, dump artifacts, runtime environments and internal screenshots are excluded from delivery.

| Check | Observed result |
|---|---|
| Backend regression/features | 149 tests, 1284 assertions passed (all 135 Batch 5 tests retained) |
| Frontend unit/component | 17 tests in 3 files passed |
| Frontend static/build | Strict Vue/TypeScript check, ESLint, Prettier and Vite production build passed |
| Existing schema files | 71 original migrations byte-preserved; one new migration, two new tables |
| Existing package versions | All prior locked Composer versions preserved; five justified PDF packages added |
| REST surface | 155 API entries, including 15 Batch 6 routes |
| Fresh installation | MySQL migrations, seeders and exam:verify passed |
| Populated Batch 5 upgrade | 59 domain-table fingerprints, password hash, APP_KEY, auth_version=7, historical audit and prior grant revocation preserved |
| Source updater | Dry run, exact installed bytes, idempotence, environment preservation, CRLF equivalence and source/migration conflict refusal passed |
| Native recovery | Real mysqldump and mysql restore to isolated empty schema; 63 table fingerprints matched; production/nonempty targets refused |
| Browser against fresh + upgraded API | Real Sanctum cookie login/logout; admin reports; CSV/XLSX/PDF downloads; hidden student privileged navigation; forbidden direct route; 390px viewport without horizontal overflow; no uncaught JS errors |
| Export parsers/rendering | PDF parsed and rendered visually with English/Ethiopic text; XLSX loaded independently with no formula nodes; CSV formula defense and long-text splitting covered in backend tests |
| Dependency audit at validation time | Composer and npm report no known advisories |

Backend evidence uses PHP 8.4.23/MySQL 8.4.6. Frontend uses Node 24.22.1/npm 11.9. Browser QA used Chrome for Testing 131.0.6778.204 after the environment's default browser download failed. Source includes an optional live browser smoke; no browser binary is shipped.

Feature tests cover scope separation, additive role/direct permissions, grant/profile validation, owner-only notifications, deduplication, announcement audience intersection/retraction and current-scope publication checks, report scope/export rights, underlying grading permission for answer-report selectors, real format generation, transactional notification rollback and production restore refusal. The live browser smoke is representative, not an exhaustive eight-actor/all-capability matrix. Earlier backend authorization tests remain included.

No production load/SLA, university UAT, complete accessibility/device audit, penetration test, offsite retention or disaster cutover certification is claimed. All 38 FR statements remain unchanged; operations functionality and the SPA foundation do not constitute all examination workflow UI screens. See BATCH6_FRONTEND.md and BATCH6_OPERATIONS.md for explicit limits. No automated test can guarantee zero defects on an unknown customized installation.
