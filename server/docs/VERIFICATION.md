# Execution evidence — Batch 1

Executed 27 October 2026 in an isolated Linux environment, using PHP **8.4.23**, Laravel **13.38.0**, MySQL Community **8.4.6**, PHPUnit **12.5.42** and the included Composer lockfile.

> **Dated record.** The "30 tests, 240 assertions" figure below was the Batch 1 foundation suite, not the
> current suite. Current verified baseline (2027-01-15, post Phase-01B cleanup): backend **218 tests /
> 1951 assertions** (Unit 5/13, Feature 213/1938, exit 0), **73 migrations**, **164 routes**, **72-table**
> schema manifest.

## Executed results

| Check | Actual result |
|---|---|
| Composer installation and package discovery | Passed; lockfile generated and included |
| Composer manifest validation | Passed with --strict |
| Composer advisory audit of locked packages | No advisories or abandoned packages reported at check time |
| PHP syntax | 166 PHP files linted; zero failures |
| Laravel Pint | Final --test check passed |
| Fresh MySQL migrations | All 69 package migrations ran successfully |
| Reference seeders | Completed; repeatability also verified by tests |
| Foundation verifier | Passed before and after rollback/re-migration |
| Automated suite | **30 tests, 240 assertions, passed** |
| Real HTTP liveness | HTTP 200; JSON status alive and correlation header |
| Real HTTP readiness | HTTP 200; JSON status ready |
| Rollback | Package migrations dropped successfully in reverse order on isolated development data |
| Re-migration/re-seeding | All migrations reapplied and seeders completed |
| Schema inventory | 69 package tables + migration ledger = 70; 94 FKs, 51 additional unique constraints, 24 CHECK constraints |

The complete passing PHPUnit output, JUnit report, migration/rollback output, schema summary and sanitized HTTP responses are in `evidence/`. Actual runtime credentials, application keys, database files, raw server logs and installed vendor files are intentionally excluded from the archive.

## What these checks establish

The source boots, connects to the target MySQL engine, creates the schema, resolves exercised model relationships, enforces tested database constraints, keeps selected grade-version references stable, protects the bootstrap password workflow, and returns the foundation API contracts. The normalization review is documented separately; test count alone is not a mathematical proof of 3NF.

## What has not been executed or completed

Windows-native execution, the optional Docker Compose route and the supplied GitHub Actions workflow were not executed in this environment. Dependencies must be installed on the user's machine from the lockfile. A passing Linux run is not a claim that their local PHP configuration is already correct.

The foundation does not implement or certify full authentication/authorization workflows, academic CRUD, question management, examination concurrency, deadline enforcement, grading/publication, role dashboards, exports, live notifications, performance capacity, usability, penetration resistance or real recovery. Those belong to subsequent batches and their own test evidence. The only administrator mutation is a controlled console bootstrap, not a public account-management API.

A dependency advisory audit is a dated result, not a permanent security guarantee. No production deployment, actual university pilot, successful restore, measured RPO/RTO or achieved response-time target is asserted.
