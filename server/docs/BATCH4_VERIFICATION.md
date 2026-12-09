# Batch 4 execution evidence

Executed 27 October 2026 against the exact delivered WU_Examination_Batch3_Examination_Preparation.zip baseline. PHP 8.4.23, Laravel 13.38.0, MySQL 8.4.6. The framework/dependency manifests and all 71 existing migration files remain unchanged. There is no new migration, table or column. Current schema: 70 package tables plus the ledger; eight actors, five proposal question types and 88 capabilities, including five Batch 4 additions.

| Check | Observed result |
| --- | --- |
| Combined PHPUnit suite | 110 tests, 876 assertions; zero failures, errors or skips |
| Retained Batch 1/2/3 regressions | Passing within the combined suite |
| Fresh MySQL migration/seed/foundation verification | Passed |
| API inventory | 125 entries: original 116 retained, nine added |
| Real HTTP cookie/CSRF student delivery | Passed on fresh AND upgraded installations |
| Real duplicate start | Resumed same attempt |
| Real typed save/false/text whitespace round trip | Passed |
| Real retry/stale-write handling | Identical retry acknowledged; conflicting stale write rejected |
| Real student key/bank protection | Paper contains no keys; question-bank access rejected |
| Real repeated submission/closed receipt/start-count retry | Passed |
| Real logout | Later identity request rejected |
| Separate PHP processes and actual MySQL row locks | Concurrency scenarios passed |
| Simultaneous starts | Both workers received one identical attempt ID |
| Conflicting same-response revision saves | Exactly one accepted and one HTTP conflict |
| Old administrative REPEATABLE READ snapshot | Could not unpublish after another process committed a new attempt |
| Populated exact Batch 3 upgrade | Passed; nothing to migrate |
| Historical records | Exact canonical fingerprints unchanged across 59 domain tables |
| Existing password hash, APP_KEY, auth_version=7 | Preserved |
| Existing audit row and older deliberate grant revocation | Preserved |
| New capabilities | Installed through one-time seeding |
| Safe source updater | Dry run, conflict refusal, CRLF acceptance, environment preservation, installed hashes, repeat no-op and original-migration protection passed |
| Upgraded PHP implementation | Byte-identical to the tested combined implementation |
| Laravel Pint | Passed |
| Composer strict validation | Passed with unchanged dependency lock |

The PHP syntax result is recorded in syntax.txt. The standalone updater is checked separately. Full test names, JUnit, HTTP booleans, concurrency booleans, route inventory, runtime versions and upgrade proof are in batch4_evidence/. Runtime credentials, real cookie values and environment files are omitted. Execution workspace paths are replaced with a neutral placeholder in evidence text.

The new tests cover schedule metadata and role boundaries; idempotent starts/resume; stable random/fixed snapshot behavior; all five normalized response types; JSON false and clearing answers; exact text whitespace; atomic batch rollback; retry/conflict versions; foreign student/question/option IDs; deadline equality and crossing during validation; idempotent submit and retake preconditions; current academic-context rechecks; end-capped late starts; disconnected expiry command/repeated invocation; scoped monitor/void authorization; lifecycle/save audit failures; client timing/status rejection; permission revocation; cross-batch unpublish/eligibility guards; and preservation of already-graded legacy response inputs.

The real HTTP probes use an actual cookie jar, PHP web server, stateful origin checks and CSRF middleware. The concurrent workers are separate bootstrapped PHP processes talking to the same real MySQL instance, rather than simulated sequential requests. These are specific correctness checks, not a large-scale load benchmark.

The populated baseline includes a synthetic academic/question/paper/eligibility/attempt/response graph. Fingerprint comparison happens after source/seeding upgrade and before activating expiry or adding HTTP test fixtures. Enabling the REAL expiry command is expected to close older due in-progress records; preservation during installation is distinct from intentional later operational transitions. Access/configuration/audit infrastructure tables may legitimately gain grants/markers/events and are checked separately.

## Limits

No zero-defect, production-capacity or complete-system claim follows from these results. Local customizations need a reviewed merge and are refused by the updater. Linux/PHP/MySQL was executed; Windows examples were not run on the user's PC. No actual university data, deployment, real cron installation, clock synchronization, backup/restore drill, penetration certification or UI accessibility test is claimed. A Vue screen/countdown/periodic save loop is not supplied. Grading execution, results, notifications, dashboards, exports and recovery remain later work.

Earlier VERIFICATION.md/BATCH2_VERIFICATION.md/BATCH3_VERIFICATION.md and their evidence folders remain historical checkpoints. This document is the combined Batch 4 checkpoint.
