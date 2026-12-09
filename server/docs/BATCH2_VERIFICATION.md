# Batch 2 execution evidence

Executed 27 October 2026 against the exact delivered Batch 1 archive, not a freshly scaffolded substitute. Runtime: PHP 8.4.23, Laravel 13.38.0, MySQL 8.4.6. The Composer manifests/lockfile and all 69 original migration files are unchanged. Two additive migrations bring the source to 71 migrations and 70 package tables plus the migration ledger.

| Check | Observed result |
| --- | --- |
| Combined PHPUnit suite, including retained foundation regressions | 63 tests, 481 assertions, zero failures/errors/skips |
| Fresh MySQL migration, reference/capability seeding and exam:verify | Passed |
| Real HTTP cookie authentication | Passed on fresh and upgraded installations |
| Missing CSRF protection | Login rejected with HTTP 419 |
| Login, identity, authorized academic request and logout | Passed with a real cookie jar |
| Held session after password reset | Rejected on next request |
| Populated exact Batch 1 database upgrade | 69 to 71 migrations, passed |
| Existing IDs, password hash and APP_KEY | Preserved |
| Academic, question, attempt and response fixture counts | Preserved |
| Existing audit row | Preserved |
| Existing administrator | New capabilities bootstrapped; real cookie login passed |
| Source updater | Dry run, local-conflict rejection, CRLF acceptance, environment preservation, exact installed hashes, repeat no-op and original-migration protection passed |
| Laravel Pint | Passed |
| PHP syntax checks | 227 backend files and standalone updater passed |
| Composer strict validation | Passed |

The fixtures are synthetic test data, never university records. HTTP checks used actual Laravel requests and CSRF tokens rather than the test framework's CSRF bypass. Credentials and cookie values are deliberately omitted from the evidence. Machine-readable and text evidence is in batch2_evidence/; JUnit paths are replaced with a neutral workspace placeholder.

The API tests cover scoped academic read/write operations, full-chain provisioning, invalid hierarchy/periods, relationship-retargeting restrictions, role/capability changes, credential-reset authorization, session revocation, sanitization, transaction rollback on audit failure, historical audit scope and enrollment constraints. Read the test names for exact coverage rather than treating a count as proof of every possible input.

This is a verified implementation checkpoint, not a promise of zero defects or a production certification. Unknown local customizations are refused by the updater and require a reviewed merge. Load/concurrency targets, deployment security, browser UI, real backup/restore and future examination workflows remain unverified or outside this batch. No deployment or change to the user's own database was performed.

The original docs/VERIFICATION.md and docs/evidence/ describe the historical Batch 1 checkpoint. This document describes the combined backend.
