# Wollo University Online Examination Management System

## Combined Batches 1–12 backend

Prepared for **WONDATIR FETENE**, Wollo University KIOT, Department of Information Technology. 27 October 2026.

Read **docs/BATCH5_API.md**, **docs/BATCH5_ACCESS.md**, **docs/BATCH5_OPERATIONS.md** and **docs/BATCH5_VERIFICATION.md** for current grading/results behavior and evidence. Batch 4 documents still describe the student delivery and scheduler contracts.

This is the continuing Laravel backend, not a replacement framework or a second application. Batch 2 implements cookie authentication, account/access management, scoped academic records, student/instructor profiles, program/section/course enrollment, teaching assignments and audit recording/read access. The original 38 FRs, eight actors and five question types are retained.

**Existing exact Batch 11 installation:** follow package-root UPDATE_FROM_BATCH11.md. Preserve actual environments, APP_KEY, grants and records. No migration, dependency change or reseeding is required for Batch 12.

### Batch 12 continuation and launch decision

Current guides: docs/BATCH12_ACCEPTANCE.md, BATCH12_DEPLOYMENT.md, BATCH12_OPERATIONS.md and BATCH12_VERIFICATION.md. All application modules from earlier batches are included. Batch 12 adds explicit proxy trust/readiness/scheduler evidence, bounded report discovery, audit history UI and final acceptance/deployment artifacts. The final planned engineering package is complete; real hosting/certificate/capacity/recovery-retention/accessibility and university UAT gates remain in package-root GO_LIVE_STATUS.json. Passing local tests is not authorization for live university examinations. Earlier guides are historical; Batch 7 recovery still applies.

### Fresh installation

Use PHP 8.4+, Composer 2 and MySQL 8.4. Work from this server directory. Node/npm are not required for backend startup.

```bash
php -v
php -m
composer --version
composer install
cp .env.example .env
```

PowerShell uses `Copy-Item .env.example .env` instead of cp. Configure local DB credentials in .env and create NEW databases before migrating. Native MySQL example (replace the password):

```sql
CREATE DATABASE wu_examination CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE wu_examination_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'wu_exam'@'localhost' IDENTIFIED BY 'YOUR_UNIQUE_LOCAL_PASSWORD';
GRANT ALL PRIVILEGES ON wu_examination.* TO 'wu_exam'@'localhost';
GRANT ALL PRIVILEGES ON wu_examination_test.* TO 'wu_exam'@'localhost';
```

Use DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT=3306, DB_DATABASE=wu_examination, DB_USERNAME=wu_exam and your own password. Existing databases must be inspected, not dropped. Production uses separate restricted runtime/schema credentials; these example grants are for local migrations/tests.

```bash
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan db:seed
php artisan exam:verify
php artisan exam:create-admin
php artisan serve --host=localhost --port=8000
```

Key generation is only for a NEW installation. Create the administrator through hidden interactive password entry; no default account exists. Reference/capability seeders create no university academic records, grade thresholds, students or operational outcomes. An optional database-only Docker Compose route remains in docs/OPTIONAL_DOCKER_MYSQL.md; Docker itself is not required by the native route.

### What now works

- SPA cookie login, logout and authenticated identity/capability context.
- Account creation, basic edits, deactivation and separately authorized password reset.
- The exact eight actor roles, action-capability grants and validated role scopes.
- College/department hierarchy, programs, periods, courses, curriculum mappings, sections and offerings.
- Student/instructor profiles, program admission relationships, semester section membership, course enrollment and instructor assignment.
- Scoped list/detail/update actions, bounded pagination/sort validation and historical relationship checks.
- Transactional audit events, protected audit views and normalized historical unit links, including deleted associations.
- Existing foundation API conventions, logging, health/readiness and normalized examination schema.

### Added in Batch 3

Question categories, append-only versions of all five question types, separate key authorization, examination types/rules, immutable grading-scale versions, offering-scoped draft authoring, exact question-version papers, independent review, release-state commands and explicit eligibility decisions now work. Follow docs/BATCH3_API.md in sequence using real university-approved reference values.

### Added in Batch 4

Student released-schedule discovery, own timed attempt allocation/resume, persisted question order, safe student-only paper DTOs, normalized autosaves with response revision checks, submission/expiry receipts, scoped participation monitoring and reasoned voiding of in-progress attempts. Existing administrative mutation guards now use the same exam identity lock/current-read protocol as starts. All 71 previous migrations and Composer manifests remain unchanged.

**Enable deadline processing:** from this server run `php artisan schedule:work` locally, or install the production scheduler described in docs/BATCH4_OPERATIONS.md. `php artisan exam:expire-attempts --limit=1000` is a real state-changing manual command. Request-time checks enforce deadlines even if the worker is delayed.

### Added in Batch 5

Objective grading runs on manual/deadline submission. Closed scripts, manual grades and reasoned corrections, exact decimal calculations, immutable result-version grade inputs, independent review, explicit publication/revocation and self-only published results now work. See docs/BATCH5_API.md for all 15 additional routes. No new migrations or Composer dependencies are needed.

Existing closed attempts can be backfilled deliberately with `php artisan exam:grade-objective-attempts --limit=100` or the scoped automatic-grading API. This writes missing objective grades, preserves corrections and does not publish anything. Empty unanswered response identities can be created for normalized grading; no student answer is fabricated.

### Included examination workflows

Batch 9 supplies examination preparation/review/release. Batch 10 supplies timed student examination-taking and staff monitoring Vue screens. Batch 11 supplies grading, result review/publication and student-result Vue screens. Batch 12 supplies the acceptance/deployment package; actual institutional go-live requires recorded external approval. Existing backend APIs remain implemented; no university thresholds or production acceptance results are invented.

### Browser authentication

Local defaults are API http://localhost:8000 and Vue http://localhost:5173. Keep localhost consistent; database host configuration is separate. Use credentialed requests, the CSRF-cookie endpoint and X-XSRF-TOKEN. No bearer tokens, public registration, email-OTP workflow or password-reset email service is introduced. Recovery is support-assisted through an authorized administrator's password-reset endpoint.

Read docs/BATCH2_API.md before integrating the frontend. Your actual .env controls origins; this source update does not overwrite it.

### Tests and evidence

Create .env.testing from .env.testing.example, set its MySQL credentials, retain DB_DATABASE=wu_examination_test, and generate a key for that NEW test environment:

```bash
cp .env.testing.example .env.testing
php artisan key:generate --env=testing
composer lint
composer format:check
composer test
```

The test database can be rebuilt. TestCase checks its resolved environment/database before migration traits run. Never use real data in it. SQLite is unsupported by the MySQL-specific migrations.

Current combined regression, real HTTP grading/publication and populated Batch 11 upgrade evidence is recorded in docs/BATCH12_VERIFICATION.md. Earlier grading/publication and MySQL concurrency evidence is retained in docs/BATCH5_VERIFICATION.md. Batch 2 evidence remains a historical checkpoint. Historical docs/VERIFICATION.md and docs/evidence describe the original Batch 1 checkpoint; they are not the current combined test count.

### Handoff directory

- docs/BATCH2_API.md: routes, payloads, browser flow and frontend integration.
- docs/BATCH2_ACCESS.md and config/batch2_access.php: explicit capabilities and initial actor grants.
- docs/BATCH2_RULES.md: cross-table integrity and conservative mutation rules.
- docs/BATCH2_NFR_STATUS.md: implemented support versus unverified targets.
- docs/FR_TRACEABILITY.md: original requirements with current delivery status.
- docs/SCHEMA_DICTIONARY.md and docs/schema.json: current columns and constraints.
- docs/NORMALIZATION.md: original rationale plus the Batch 2 amendment.
- docs/BATCH2_VERIFICATION.md: actual execution evidence and limits.

The delivered combined source already includes Batches 1–12. Do not copy earlier migration ZIPs into it. The GitHub workflow assumes server is the repository root; a client/server monorepo needs its workflow at the repository root with the run working directory set to server. No GitHub repository, CI run or production deployment has been created for you.

### Batch 6 client
The sibling ../client directory contains the Vue SPA. Follow its README after creating an administrator. Keep the API origin http://localhost:8000 and client origin http://localhost:5173 consistent with CORS and Sanctum configuration.
