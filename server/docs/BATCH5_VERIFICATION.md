# Batch 5 execution evidence

Executed 27 October 2026 against the exact delivered WU_Examination_Batch4_Student_Delivery.zip baseline. Runtime: PHP 8.4.23, Laravel 13.38.0, MySQL 8.4.6. All 71 earlier migration files and both Composer manifests/lockfile remain unchanged. There is no new migration, table or column. Current schema: 70 package tables plus the ledger, eight actors and five proposal question types. There are 98 capability rows, including ten Batch 5 additions.

| Check | Observed result |
| --- | --- |
| Combined PHPUnit suite | 135 tests, 1,202 assertions; zero failures, errors or skips |
| Prior foundation/identity/authoring/delivery regressions | Retained and passing within the combined suite |
| PHP syntax | 261 backend PHP files passed; standalone updater passed separately |
| Laravel Pint | Passed |
| Composer strict validation | Valid; dependency manifests unchanged |
| Fresh MySQL migration, seeding and foundation verification | Passed |
| API inventory | All 125 original method/URI/name entries retained, plus 15; 140 total |
| Real cookie/CSRF grading and publication flow | Passed on fresh AND upgraded sources |
| Submission objective grading | MCQ and explicit false boolean scored automatically |
| Real manual grades and exact totals | 45.0000 / 50.0000, weighted 27.00 for synthetic 30% fixture |
| Unpublished result/student script boundaries | Rejected |
| Independent approval | Calculator self-approval rejected; another authorized user approved |
| Published snapshot/correction | Old total remained 45.0000 until reviewed replacement published 47.0000 |
| History and revocation | Old grade/result inputs retained; active result hidden after revocation |
| Separate PHP processes with real MySQL locks | Correctness scenarios passed |
| Concurrent automatic retries | One grade revision per objective response; other worker preserved existing grades |
| Distinct manual graders, same expected revision | Exactly one accepted and one conflict |
| Distinct calculators, same expected result number | Exactly one accepted and one conflict |
| Old administrative REPEATABLE READ snapshot | Could not publish after a separately committed grade correction |
| Populated exact Batch 4 upgrade | Passed; nothing to migrate |
| Historical preservation | Canonical row fingerprints unchanged across 59 domain tables |
| Existing password hash, APP_KEY and auth_version=7 | Preserved |
| Existing audit row and deliberate older grant revocation | Preserved |
| Checked source updater | Dry run, local-conflict refusal, CRLF acceptance, actual environment preservation, installed-file hashes, repeat no-op and original-migration protection passed |
| Upgraded PHP implementation | Byte-identical to the tested combined source |

The populated baseline includes synthetic academic/question/paper/attempt/response records AND pre-existing manual grade, result-version input, review and active publication rows in the exact Batch 4 schema. These records are present before fingerprint capture. Source installation/seeding does not grade, close, calculate or publish them. Later operational grading/expiry commands deliberately add history and are a separate boundary.

The two earlier Batch 4 deadline assertions now check that no late typed answer is stored and that only expected unanswered objective grading baselines are created. The old zero-response-row assumption would be incorrect once automatic grading legitimately needs response identities; the late-answer protection and deadline checks remain exercised. No prior FR or actor was removed.

New tests cover closure-time MCQ/boolean grades and missing/false answers; manual bounds/corrections; preserved objective overrides; live/voided rejection; exact full result and weighting; independent calculator and selected-manual-grader rejection; unpublished/foreign-student/private-script boundaries; immutable published totals and atomic replacement; stale approval/input checks; revocation and rejection history; same-assignment scope; calculated-version preconditions; exact decimal band boundaries; matching exact/per-pair rules including 3.3333 repeating-fraction rounding; MCQ exact-set partial rejection; bounded repeatable legacy backfill; failed calculation/publication audit rollback; malformed foreign grade-input rejection; and historical course completion/self permission revocation.

HTTP probes use actual cookie jars, a real PHP web server, stateful-origin checks and CSRF middleware, not the test framework's CSRF bypass. Concurrent workers are distinct bootstrapped PHP processes sharing real MySQL. Their checks establish only the listed correctness scenarios, not throughput capacity.

Evidence files are in batch5_evidence/. Credentials, cookies and actual environment files are omitted. Execution workspace paths in text/JUnit are replaced with a neutral placeholder. Earlier verification documents/evidence remain historical checkpoints.

## Limits

These results are not a zero-defect, complete-system or production-readiness guarantee. Locally edited sources require review and are refused by the updater. Linux/PHP/MySQL execution was tested; Windows examples were not run on the user's PC. No real university marking scheme, retake policy, operational records, deployment, scheduler installation, backup/restore drill, load SLA or penetration certification is claimed. Vue screens, notifications, reports/exports, dashboards and recovery remain later work.
