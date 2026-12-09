# Batch 3 execution evidence

Executed 27 October 2026. Source starts from the exact delivered WU_Examination_Batch2_Identity_Academics.zip. PHP 8.4.23, Laravel 13.38.0, MySQL 8.4.6. The Composer manifests/lockfile and all 71 existing migration files are unchanged. There is no new migration, table or column in Batch 3. Current schema: 70 package tables plus the migrations ledger; eight actors and five proposal question types retained; 83 capabilities total, including 12 new operational capabilities.

| Check | Observed result |
| --- | --- |
| Combined PHPUnit suite | 86 tests, 700 assertions, zero failures, errors or skips |
| Existing foundation/identity/academic regressions | Retained and passing within the combined suite |
| PHP syntax | 237 backend PHP files passed; standalone updater passed separately |
| Laravel Pint | Passed |
| Composer strict validation | Passed; dependency manifests unchanged |
| Fresh MySQL migration/seed/verification | Passed |
| API routes | 116 total, including all 80 original entries and 36 additions |
| Real HTTP authoring over cookie sessions | Passed on fresh AND upgraded sources |
| Real missing-CSRF login | Rejected with HTTP 419 |
| Real category/question/key creation | Passed; ordinary reads omit keys |
| Real paper/submit/review/release/eligibility flow | Passed; self-review rejected, another reviewer approved |
| Real logout | Further identity read rejected |
| Populated exact Batch 2 upgrade | Passed; nothing to migrate |
| Historical data preservation | Exact row fingerprints unchanged for 59 domain tables |
| Existing password hash, APP_KEY and nondefault auth_version=7 | Preserved |
| Existing audit record and deliberate older grant revocation | Preserved |
| New capability grants | Installed through the one-time Batch 3 seeder |
| Checked source updater | Dry run, conflict refusal, CRLF-only acceptance, .env preservation, exact installed files, repeat no-op and original-migration protection passed |
| Upgraded PHP source comparison | Byte-identical to the combined implementation tested |

The populated upgrade contains synthetic academic records, questions, examination paper, eligibility, an attempt and saved response graph from the retained original fixture. Preserving only row counts would be weaker evidence, so this run compares canonical row fingerprints of the 59 domain tables. Operational/access deployment tables may legitimately gain capability/grant/marker/audit rows; these are excluded from the unchanged-domain fingerprint set and checked separately where specified.

New tests cover all five normalized question types; immutable/stale versions; course and assignment boundaries; author ownership; category cycles/renames; separate metadata/paper/key grants; full independent review/release sequence; immutable reviewed papers and cloned history; decimal scales/rules; matching eligibility; existing-attempt guards; closed offerings; wrong-course/repeated logical paper questions; scope borrowing; audit failure rollback; sensitive content exclusion from audit; and malformed legacy keys. Test names show the exact scenarios.

The HTTP probes use Python's real cookie jar and Laravel's actual web server, CSRF middleware and authenticated API. They do not rely on the testing framework's CSRF bypass. Synthetic passwords/cookies and actual runtime environment files are omitted. The included JUnit/text evidence replaces the execution workspace path with a neutral placeholder.

## Limits

These are execution results for the delivered baseline, not a zero-defect or production-readiness guarantee. Unknown local edits require a reviewed merge and are refused by the updater. Linux/PHP/MySQL execution was tested; the Windows command examples were not executed on the user's PC. No deployment, backup/restore drill, concurrent-user SLA, penetration certification, Vue UI or accessibility test is claimed. Attempts/autosave/deadlines, grading execution, results, notifications, dashboards and exports remain later work.

This is the current checkpoint. docs/VERIFICATION.md, docs/BATCH2_VERIFICATION.md and their evidence folders remain historical Batch 1/2 records.
