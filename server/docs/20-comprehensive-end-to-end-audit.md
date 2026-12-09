# Comprehensive End-to-End Audit — WU Examination Management System

**Audit ID**: PROMPT-23
**Date**: 2026-12-08
**Auditor**: Independent code and test audit (no source modification)
**Audited revision**: `WU_Examination_Batch12/combined/{server,client}` as present in the working folder
**Backend**: Laravel 13.38.0 / PHP 8.5.0 (CLI, Windows) / MySQL 8.4 (local server on 127.0.0.1:3306)
**Frontend**: Vue 3.5 / TypeScript 5.9 / Vite 7.3 / Node 24.22.0 / npm 11.19.1

---

## 1. Executive summary

The backend is the strong half of this system. **214 automated tests (1,835 assertions) across 21 test classes pass with zero failures, zero skips and zero risky tests** against a real MySQL database, and the running application was observed to serve `/api/v1/health` with HTTP 200 and to reject unauthenticated access with the correct JSON 401 contract. Examination delivery, optimistic answer saving, deadline enforcement, automatic grading, append-only manual marking, exact-decimal result calculation, independent review/approval, publication/revocation and audit logging are implemented with genuine transactional and locking discipline, and the tests exercise real concurrency, boundary and authority cases rather than happy paths.

The frontend is not releasable as it currently stands. **`npm run type-check`, `npm run lint` and `npm run build` all fail.** TypeScript reports five `TS2349` errors in three grading/result pages, and ESLint reports one `no-undef` error. The TypeScript errors are not cosmetic: `draftGuard()` was refactored to return an object, but `GradingScriptPage.vue`, `AttemptResultsPage.vue` and `ResultVersionPage.vue` still call the returned value as a function. At runtime that is a `TypeError`, and because those pages render no confirmation panel, a dirty grading screen also leaves Vue Router with a promise that can never resolve — the user is trapped on the page with no way out except a hard reload.

Fourteen native `window.confirm()` calls also remain, including the student's examination-exit confirmation, and the shipped `dist/` build predates 19 source files (including the broken ones).

The previous reports in this repository (root `VALIDATION_SUMMARY.md`, `REVIEW_REPORT.md`, and `docs/implementation-status.md`) state that TypeScript, ESLint and the production build "ALL PASS". That statement is not true of the current tree.

**Verdict: NOT READY FOR UAT. NOT READY FOR PRODUCTION.** The blockers are narrow, well-understood and enumerated in §14; nothing found requires re-architecting the system.

| Metric | Count |
| --- | --- |
| Functional requirements assessed | 38 |
| Verified | 34 |
| Partially verified | 3 |
| Defective | 1 |
| Missing | 0 |
| Blocked by environment / test data | 0 (manual UAT as a whole is blocked — see §13) |
| Critical findings | 2 |
| High findings | 3 |
| Medium findings | 5 |
| Low findings | 5 |
| Backend tests passed / failed / skipped / blocked | 214 / 0 / 0 / 0 |
| Frontend tests passed / failed / skipped / blocked | 128 / 0 / 0 / 0 |
| Frontend type-check / lint / build | FAIL / FAIL / FAIL |

---

## 2. Audit scope and methodology

### 2.1 Scope

- Backend: `combined/server` — routes, controllers, services, policies, middleware, models, 73 migrations, seeders, console commands, 21 test classes.
- Frontend: `combined/client` — 25 test files, 37 pages, 23 components, Pinia store, router, HTTP layer, Tailwind styles.
- Database: MySQL 8.4 schema as defined by migrations, exercised through the test suite's real database.
- Explicitly out of scope: production hosting, DNS/TLS, university policy, NFR capacity targets. Nothing was deployed, published or migrated.

### 2.2 Method

Three evidence tiers were kept strictly separate throughout this report:

1. **Static inspection** — reading the actual current source. Used for authorization paths, schema constraints, and defects whose cause is deterministic in the language semantics (for example, calling a returned object).
2. **Automated execution** — the repository's own suites, run unmodified:
   - `php artisan test` → `test-backend.log`
   - `npm run test`, `npm run type-check`, `npm run lint`, `npm run build` → `test-client.log`
   Both raw logs are retained at `docs/audit-evidence/`.
3. **Runtime observation** — `php artisan serve` on `127.0.0.1:8011`, then real HTTP requests to `/api/v1/health`, `/api/v1/ready`, `/api/v1/users` and `/api/v1/student/results`. The server was stopped afterwards.

No source file, migration, test, fixture or grading rule was changed. No migration was run. No seed was applied. No production data was read.

### 2.3 What "verified" means here

A requirement is marked **Verified** only when (a) backend logic was inspected and found coherent, (b) at least one automated test exercises the behaviour and passes, and (c) no contradicting defect was found in the layer that delivers it to a user. A route existing, or a page existing, was never accepted as evidence on its own — which is precisely how the frontend build failure and the grading-page `TypeError` surfaced, since both existed alongside a documented "ALL PASS".

---

## 3. Project structure and implementation baseline

```
WU_Examination_Batch12/
├── combined/
│   ├── server/          Laravel 13 API (routes/api.php = single v1 surface, 160 entries)
│   │   ├── app/         39 controllers, 42 services, 15 policies, 4 middleware
│   │   ├── database/    73 migrations, 7 seeders
│   │   ├── docs/        batch evidence + FR_ACCEPTANCE.csv, NFR, RBAC defaults
│   │   └── tests/       21 classes (19 Feature, 2 Unit) + 5 support fixtures
│   ├── client/          Vue 3 SPA (37 pages, 23 components, 25 test files)
│   └── deploy/          templates (not executed by this audit)
├── GO_LIVE_STATUS.json  external gates retained as NOT_APPROVED
└── REVIEW_REPORT.md     Batch 12 review record
```

Observed baseline facts:

- All API routes sit behind `browser.session` + `auth:sanctum` + `active.session` + `throttle:api`, except health/ready and the three auth entry points (which carry `browser.session:login` and `throttle:login`).
- Authentication is Sanctum first-party SPA session cookies. `RequireBrowserSession` explicitly rejects any bearer token, so there is no token path to attack.
- Every attempt, grade and result mutation runs inside `DB::transaction(..., 3)` with `lockForUpdate` on the identity, attempt or version row, and re-reads permissions inside the lock (`GradingAccess::run`, `StudentExaminationAccess::fresh`, `ControlPlane`).
- Audit rows are insert-only: no update or delete route exists for `audit_logs`, and `AuditService::sanitize()` redacts password/token/secret/answer/correct_answer/explanation keys.

---

## 4. FR-01 to FR-38 traceability matrix

Status key: **V** = implemented and verified · **P** = implemented but partially verified · **D** = implemented but defective · **M** = missing · **B** = blocked by environment.

| FR | Requirement (short) | Backend | Frontend | DB | Authz / validation | Tests | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| FR-01 | Login / logout | `AuthController` | LoginPage | users, sessions | throttle:login, regenerate, auth_version | AuthenticationTest, AuthenticationAdminE2ETest | **V** |
| FR-02 | User management | `UserController` | AccountsPage | users | `users.manage`, self-deactivation & last-manager guards | AccountsAndAccessTest | **V** |
| FR-03 | RBAC | `AccessController`, `AccessControl` | AccessPage, UserRoleAssignments | roles, permissions, role_user, direct grants | scope-bound per assignment (no cross-role union) | ScopeAndAuditTest, BatchTwelveReleaseTest | **V** |
| FR-04 | Student management | `StudentProfileController` | AcademicResourcePage | student_profiles | unit/self scope | AcademicManagementTest | **V** |
| FR-05 | Instructor management | `InstructorProfileController`, assignments | AcademicResourcePage | instructor_profiles, instructor_assignments | `assigned` scope | AcademicManagementTest, BatchFiveGradingTest | **V** |
| FR-06 | College/department/program/course/section | 5 controllers | AcademicHubPage + 14 resources | academic_units (+types), programs, courses, sections | unit tree + cycle guards | AcademicManagementTest | **V** |
| FR-07 | Course management | `CourseController`, `ProgramCourseController` | AcademicResourcePage | courses, program_courses | unit scope | AcademicManagementTest | **V** |
| FR-08 | Examination scheduling | `ExaminationController::schedule` | ExaminationDetailPage | examination_revisions (window) | release capability + window checks | BatchThreeAuthoringTest, BatchNineWorkspaceTest | **V** |
| FR-09 | Examination creation | `ExaminationController::store` | ExaminationCreatePage | examinations, revisions | `examinations.manage` | BatchThreeAuthoringTest | **V** |
| FR-10 | Question bank | `QuestionBankController` | QuestionBankPage | questions, versions, categories | `question_bank.*`, author/unit rules | BatchThreeAuthoringTest | **V** |
| FR-11 | Five question types | `QuestionBank`, `AttemptAnswers` | QuestionEditor, StudentAnswer | 12 type/option/key tables | per-type normalisation | BatchThreeAuthoringTest, BatchFourDeliveryTest | **V** |
| FR-12 | Paper preparation | `ExaminationAuthoring::paper` | ExaminationDetailPage | examination_questions | exact-version pinning, computed total | BatchThreeAuthoringTest, BatchNineWorkspaceTest | **V** |
| FR-13 | Configuration (duration/order/marks/limits) | `ExaminationConfigurationController` | ExaminationConfigurationPage, ExamSettingsForm | revision columns | typed rules from `system_settings` | BatchThreeAuthoringTest, BatchNineWorkspaceTest | **V** (option-order randomisation intentionally not implemented) |
| FR-14 | Eligibility | `eligible` decisions + `StudentExaminationAccess` | ExaminationEligibility | examination_eligibilities | re-checked at start and every live call | BatchThreeAuthoringTest, BatchFourDeliveryTest | **V** |
| FR-15 | Publication | publish/unpublish/cancel | ExaminationReviews | revision status | active-attempt guards | BatchThreeAuthoringTest, BatchNineWorkspaceTest | **V** |
| FR-16 | Student access | `StudentExaminationController::schedules` | StudentExaminationsPage | eligibility + enrollment join | self-only, SQL-paginated | BatchFourDeliveryTest, BatchTenDeliveryWorkspaceTest | **V** |
| FR-17 | Delivery UI | `AttemptPresenter::live` allowlist DTO | StudentAttemptPage | attempt_questions, responses | no keys/review/scale fields | BatchFourDeliveryTest | **V** |
| FR-18 | Timer | deadline allocation, `expire()` | server-anchored countdown | deadline_at + CHECK | clock read after lock waits | BatchFourDeliveryTest | **V** |
| FR-19 | Submission | `ExaminationAttempts::submit` | StudentAttemptPage | attempts.status | idempotent, freeze-on-submit | BatchFourDeliveryTest | **V** |
| FR-20 | Autosave | `save()` with `expected_save_revision` | 10 s serialised autosave, replay, conflict UI | responses.save_revision | optimistic locking, atomic batch | BatchFourDeliveryTest, BatchTenDeliveryWorkspaceTest | **V** |
| FR-21 | Attempt management | start/resume/limit/void | StudentAttemptsPage, monitoring | attempt_no unique | count precondition, scope | BatchFourDeliveryTest, BatchTenDeliveryWorkspaceTest | **V** |
| FR-22 | Automatic grading | `AutomaticGrading` | GradingScriptPage (auto retry) | grade_revisions | exact MCQ set, TF, matching rules | BatchFiveGradingTest | **V** |
| FR-23 | Manual grading | `GradeBook::manual`, corrections | GradingScriptPage, GradeEditor | grade_revisions (append-only) | `grading.manual` / `grading.override` + reason + stale check | BatchFiveGradingTest (backend), none (page) | **D** — see AUD-02 |
| FR-24 | Result calculation | `ResultMath` (bc maths) | AttemptResultsPage, ResultTotals | result_versions, result_version_grades | exact-paper coverage, pinned scale | BatchFiveGradingTest | **V** (backend); page cannot reload — AUD-02 |
| FR-25 | Review / approval | `ResultWorkflow` | ResultVersionPage | result_reviews | calculator & selected graders excluded | BatchFiveGradingTest | **V** (backend); page branching via broken `discard()` — AUD-02 |
| FR-26 | Publication | publish / replace / revoke | ResultVersionPage | result_publications | independent approval record required | BatchFiveGradingTest | **V** |
| FR-27 | Student result access | `StudentResultController` | StudentResultsPage, StudentResultPage | publications | self-only, no scripts/feedback/keys | BatchFiveGradingTest, BatchElevenResultsWorkspaceTest | **V** |
| FR-28 | Reports | `ExaminationReports` (5 kinds) | ReportsPage | all | separate content grants, SQL pagination | BatchSixOperationsTest | **V** |
| FR-29 | Participation tracking | monitoring + receipts | AttemptMonitoringPage, AttemptMonitorDetailPage | attempts, responses | `attempts.view` scope, no answers | BatchFourDeliveryTest, BatchTenDeliveryWorkspaceTest | **V** |
| FR-30 | Notifications / announcements | `CommunicationController`, `NotificationDispatch`, reminder command | NotificationsPage, AnnouncementsPage | notifications, announcements (+3 target tables) | audience intersection, retraction honoured | BatchSixOperationsTest | **P** — in-app only; no mail/SMS transport configured |
| FR-31 | Record management | normalised history tables | history views | 20+ history tables | scoped reads | SchemaIntegrityTest, BatchFiveGradingTest | **V** |
| FR-32 | Audit trail | `AuditService`, `AuditScopeResolver` | AuditPage | audit_logs, audit_log_units | insert-only, redaction, scoped reads | ScopeAndAuditTest, AuthenticationAdminE2ETest | **V** |
| FR-33 | Examination security | key gating, closed-script reads | GradeEditor, QuestionVersionView | — | `question_bank.keys`, `grading.view` | ScopeAndAuditTest, BatchFiveGradingTest | **V** |
| FR-34 | Backup / recovery | `DatabaseBackup`, `DatabaseRestoreIsolated`, `RecoveryEvidence` | BackupsPage, RecoveryVerification | backup_runs | global manage grant; refuses operational DB | BatchSevenRecoveryTest | **P** — verified only against an isolated synthetic snapshot |
| FR-35 | Dashboards | `OperationsController::dashboard` | DashboardPage | — | per-widget permissions | BatchSixOperationsTest | **V** |
| FR-36 | Export | `ReportExport` (csv/xlsx/pdf) | ReportsPage | — | separate export grant, formula escaping | BatchSixOperationsTest | **V** |
| FR-37 | Examination history | retained versions/attempts/grades | ResultVersionPage, WorkflowHistory | version tables | scoped historical reads | BatchFiveGradingTest, BatchElevenResultsWorkspaceTest | **V** |
| FR-38 | System configuration | academic years, semesters, exam types, grading scales, exam rules | ExaminationConfigurationPage, academic resources | system_settings | global manage for writes | AcademicManagementTest, BatchNineWorkspaceTest | **P** — generic "system-wide settings" surface limited to the `examination.rules` key |

**Summary**: 34 verified · 3 partially verified · 1 defective · 0 missing · 0 blocked at code level.

---

## 5. Module-by-module audit results

| Module | Result | Basis |
| --- | --- | --- |
| Identity / auth | Sound | dummy-hash login path, session regeneration, `auth_version` invalidation, throttle plus `Retry-After` asserted |
| RBAC | Sound, and unusually careful | permission and scope must come from the *same* assignment; direct grants are separate and cannot borrow a role's global scope; tested |
| Academic structure | Sound | hierarchy with cycle prevention, FK-bound unit checks, out-of-unit IDs tested |
| Question bank / authoring | Sound | immutable content versions, exact-version paper composition, key reads gated by a separate capability |
| Delivery | Sound | safe allowlist DTO, persisted question order, deadline read after lock waits, late answers never persisted |
| Grading backend | Sound | append-only revisions, reason required for correction, stale-revision 409, max-mark bound via `bccomp` |
| Grading frontend | **Broken** | `discard()` called on an object → `TypeError`; route-leave promise never resolves (AUD-02) |
| Results / publication | Sound | exact bcmath, unrounded band selection, atomic replacement, no resurrection of revoked versions |
| Reporting / export | Sound | SQL-side scoping and pagination, real CSV/XLSX/PDF, formula-injection escaping |
| Operations / recovery | Sound within its stated boundary | signed schema/row evidence, tamper-negative test, refuses the operational database |
| Client build pipeline | **Broken** | type-check, lint and build all exit non-zero (AUD-01) |
| Client UX consistency | Mixed | shared banner classes exist but are used in only 9 places; 14 native confirms; numeric course filters |

---

## 6. End-to-end business workflow results

Workflow steps 1–11 were assessed as **code + automated-test verified**; none were executed manually through a browser in this audit, because no seeded application database exists on this machine (§13).

| # | Workflow | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Administrator creates / activates users and assigns roles | Verified | `AuthenticationAdminE2ETest` (11-step journey), `AccountsAndAccessTest` |
| 2 | Academic structures + course assignment | Verified | `AcademicManagementTest`, `BatchEightWorkspaceTest` |
| 3 | Instructor authors questions and configures an examination | Verified | `BatchThreeAuthoringTest`, `BatchEightWorkspaceTest`, `BatchNineWorkspaceTest` |
| 4 | Independent review and publication | Verified | `BatchThreeAuthoringTest`, `BatchNineWorkspaceTest` (self-review blocked, metadata-only actor gets no paper) |
| 5 | Eligible student accesses and completes | Verified | `BatchFourDeliveryTest`, `BatchTenDeliveryWorkspaceTest` |
| 6 | Answers persist; submission recorded | Verified | autosave revisions, replay, conflict 409, idempotent submit, atomic batch rollback |
| 7 | Grader marks the attempt | **Backend verified, UI defective** | `BatchFiveGradingTest` passes; `GradingScriptPage.select()` throws at runtime (AUD-02) |
| 8 | Verifier reviews | Backend verified; UI affected | `ResultWorkflow::independent` + `BatchFiveGradingTest`; page branching calls the same broken `discard()` |
| 9 | Officer approves / publishes | Verified | `BatchFiveGradingTest` (stale-input refusal, atomic replacement) |
| 10 | Student views released result | Verified | self-only query, 404 for others, revocation immediate |
| 11 | Audit records important actions | Verified | `ScopeAndAuditTest`, audit failure rolls back the business transaction in delivery and grading suites |

Student-journey specifics requested by the brief: discovery (SQL-paginated, window state), eligibility feedback (explicit `window_state` and server refusal), instructions (collapsible, present before start and inside the attempt), start confirmation (focus moved to the heading, server re-check), launch, timer (server-anchored; client clock cannot extend the deadline), autosave (10 s, serialised, acknowledged), network loss (editing paused, banner explains acknowledged-only guarantee), refresh/resume (explicit resume path, original order and deadline retained), navigation (per-question nav with `aria-current`), submission (confirmation panel, flush-then-freeze), duplicate submission (idempotent `already_submitted`), receipt, history. One gap in that journey: the submit-confirmation panel opens without moving focus (AUD-09), and leaving the page still uses a native `window.confirm` (AUD-03).

---

## 7. Database and data integrity findings

**Sound.** The schema is the most disciplined part of the system.

- 73 migrations, MySQL-only by explicit guard (`RuntimeException` on any other driver), InnoDB/utf8mb4.
- Real CHECK constraints, not just validation: `deadline_at > started_at`, `submitted_at >= started_at`, `attempt_no > 0`, `save_revision > 0`, `revision_no > 0 AND score >= 0`, `revoked_at >= published_at`.
- Unique keys enforce the invariants the code relies on: `(examination_eligibility_id, attempt_no)`, `attempt_question_id` on responses (one response per question per attempt), `(response_id, revision_no)` on grades, `result_version_id` on publications.
- Every foreign key is `restrictOnDelete`/`restrictOnUpdate` — there is no cascading delete anywhere, so orphaned attempt/response/grade/result rows cannot be produced by deletion, and historical records cannot be silently lost by removing a parent.
- JSON columns are used only for audit payloads and typed rule sets.
- Transaction boundaries are explicit (`DB::transaction(..., 3)` = three deadlock retries) and the lock order is documented in the code (identity → eligibility → revision → attempt).

Observations, none of which is a defect:

- Soft deletion is deliberately absent; history is retained through version tables (question_versions, examination_revisions, result_versions, grade_revisions) plus `restrict` FKs. This satisfies historical retention without a `deleted_at` convention.
- `attempts.status` is a four-value ENUM; there is no `expired` state — expiry maps to `auto_submitted`, which is correct for grading.
- The performance-index migration (`2026_12_06_203136`) adds `audit_logs.created_at` and `examination_attempts(examination_revision_id, status)`; both are meaningful for the queries observed in `AttemptMonitorController` and `AuditController`.

No orphan, missing-constraint, unsafe-deletion or race-condition defect was found in the schema. A concurrent-double-start race is explicitly prevented by `lockForUpdate` on `examination_eligibilities` plus the `(eligibility, attempt_no)` unique key.

---

## 8. Security findings

**No critical or high backend security defect was found.** Tested and observed controls:

| Control | Observation |
| --- | --- |
| Session security | Sanctum stateful SPA only; bearer tokens explicitly rejected (`RequireBrowserSession`); session regenerated on login; `auth_version` revalidated on every request (`EnsureActiveSession`) |
| Authorization on every endpoint | Every non-public route is inside the authenticated group; sensitive operations additionally re-require the exact capability inside the transaction |
| Role escalation | Permission and scope must come from the same assignment; direct-permission grants cannot inherit a role's global scope — explicitly tested |
| IDOR / cross-user leakage | Student attempt access is self-scoped by a subquery on `course_enrollments.student_id`; cross-student and cross-question IDs rejected in tests |
| Answer-key exposure | Keys only via `question_bank.keys`; `AttemptPresenter::live()` is an explicit allowlist (no keys, scale, review or bank metadata) — asserted by test |
| Mass assignment | Allowed-fields validation (`Input::data` with explicit rule sets); a test asserts unreviewed mass assignment is rejected |
| SQL injection | Parameterised query builder throughout; the only raw fragments are fixed `whereRaw('1 = 0')` / correlated-count subqueries with no user input |
| XSS | Vue auto-escaping; no `v-html` in the inspected pages; exports are the only HTML generation and they `htmlspecialchars` every cell |
| CSRF | Sanctum stateful + `XSRF-TOKEN`; invalid-CSRF behaviour was verified in the prior HTTPS run and the SPA repairs CSRF explicitly |
| Rate limiting | `throttle:api` (60/min default), `throttle:login` per identity and per IP, forgot-password 3/min per email |
| Password reset | 64-char token stored bcrypt-hashed, 60-minute expiry, one-time use, `auth_version` bump on use, no email enumeration, audit record |
| Sensitive data in logs/responses | `AuditService::sanitize()` redacts password/token/secret/answer/correct_answer/explanation; health endpoint leaks only `alive`/`ready`; readiness logs only the exception class |
| File upload/download | No user file upload exists (out of scope for this system); downloads are generated reports with bounded size (2 MB text cap) |
| Audit log integrity | Insert-only; no update/delete route; scoped reads only |
| Separation of duties | Calculator and every selected manual grader/corrector excluded from review; publication requires an independent approval record — three separate tests |

Hardening observations (not defects): forgot-password throttles per email only, so a hostile party can consume a victim's 3/min quota and briefly delay a legitimate reset (AUD-14, Low); password reset tokens are not bound to a browser fingerprint (acceptable for this threat model).

---

## 9. Performance and concurrency findings

### 9.1 XVP-01 `AttemptPresenter::live()` — rechecked, fix intact

`AttemptPresenter::live()` now issues a fixed set of batch queries (attempt questions, exam questions, versions, types, choice settings/options, matching settings/left/right, responses, and four answer-type tables) and builds the DTO in memory. `tests/Feature/AttemptPresenterQueryCountTest.php` asserts both an absolute ceiling (≤ 15 queries for a 5-question paper) and invariance across two identically sized papers; both pass in this run. **The optimisation is real and regression-protected.**

### 9.2 But the claim around it overstates the fix

The documented N+1 fix is described as covering the grading display. It does not. `GradingController::show()` still loops:

```php
foreach ($d['questions'] as &$item) {
    $q = $this->book->question($a, $item['attempt_question_id']); // 4 queries each
    ...
}
```

`GradeBook::question()` performs four separate queries (attempt_questions, examination_questions, question_versions, question_types) and is called once per question, so a 30-question script costs ~120 queries on top of the presenter's fixed cost. The batch loading that was added covers responses and grade revisions only. No query-count test covers this controller. (AUD-05, Medium — static evidence, not runtime-measured.)

### 9.3 Other performance observations

- `StudentResultController::index()` calls `present()` per row, and `present()` runs a count, three lookups and the full `ResultMath::forVersion()` (which itself runs 2 + 2 + N queries). With `per_page=20` this is roughly 20 × (6 + N) queries. Acceptable for a student's own short result list, unbounded in principle. (AUD-06, Medium.)
- `AutomaticGrading::forAttempt()` is O(N) queries per question by design. It runs at submission/expiry inside the attempt lock; for a 30-question paper this lengthens the submission transaction. Worth measuring under load, not a defect at this scale.
- Report discovery (`OperationsController::reportOptions`) and audit listing paginate in SQL with scope applied in the query — the earlier "pluck all authorised IDs" pattern is gone.
- Frontend: autosave batches up to 50 answers per request; polling is 10 s (save) / 30 s (sync) and skipped when the tab is hidden; `usePagedRows` refuses overlapping loads. No unbounded payload was found.
- **Concurrency**: double start, double submit, stale save, stale grade, stale result version, concurrent publication and void-during-grading are all covered by row locks plus 409s and are exercised by tests. Load/soak performance remains unmeasured — see §13.

---

## 10. UI/UX and accessibility findings

### 10.1 The previously reported issues — rechecked

| Reported issue | Current state |
| --- | --- |
| Remaining native `window.confirm()` | **Resolved (Prompt 25).** No call sites remain in `src` — only prose comments. Question archive now also uses `ConfirmDialog`, and a source-scanning test fails if a native call returns. (AUD-03, §20) |
| Student examination exit confirmation | **Resolved.** Unsaved-work exits use the inline, focus-managed `ConfirmDialog`/`draftGuard` pattern; no blocking browser dialog. |
| Course ID numeric filters | **Resolved (Prompt 25).** Both list filters use `ReferencePicker` bound to `/courses` under `courses.view`; the question bank shows `CS301 · Database Systems (#1)` and still sends `course_id`. (AUD-08, §20) |
| Table header semantics | **Resolved (Prompt 25).** All 13 remaining headers carry `scope="col"`; the grading-band table also gained an `sr-only` caption. (AUD-07, §20) |
| Inconsistent feedback banners | **Partially fixed.** `.banner-success/.banner-error/.banner-warn` are defined in `style.css` and used in 9 places; Login/Forgot/Reset-password and several panels still hand-roll red/amber classes (AUD-10) |
| Keyboard behaviour of tab-like controls | **Unchanged.** QuestionBankPage, ExaminationConfigurationPage and ExaminationDetailPage use `aria-pressed` toggle buttons — operable by Tab/Enter — but no roving tabindex or arrow keys (AUD-11) |
| Confirmation panel focus management | **Resolved for AUD-09 (Prompt 25).** The student submit panel is now `ConfirmDialog`: focus moves to its named heading, Escape cancels, focus returns to the trigger, and confirm is disabled while saving, refreshing or offline. AUD-02 is fixed separately (§19). |
| Sidebar text sizing | **Fixed.** Nav links are `text-sm` (14 px); section label is 10 px uppercase but is a group label, not a link |

### 10.2 What is genuinely good

Skip link to `#main`; per-route `document.title` with a `router.afterEach` focus move to `main h1`; `aria-live` on save state and timers with `aria-live="off"` on the countdown (correct — it would otherwise announce every second); `role="alertdialog"` on the confirm panel; `aria-current="step"` on question navigation; `aria-expanded` on toggles; `inert` on the closed mobile sidebar; `sr-only` "(Unread)" on notifications; labelled inputs throughout the inspected pages; loading/empty/error states centralised in `DataState` with `role="status"`/`role="alert"` and a Retry action; reduced-motion classes on animations; dates rendered in a single consistent display format.

### 10.3 Role-by-role usability assessment (source inspection only)

1. **System Administrator** — Accounts, Access, Audit, Backups, Configuration are all discoverable and permission-gated. Raw IDs appear in audit detail and some lists.
2. **Registrar** — 14 academic resources behind one hub; forms are dense but labelled; unit scoping is visible only implicitly. Course/student cross-references are by ID.
3. **Dean** — read-only unit-scoped dashboards and reports exist; no college-level aggregate view beyond the dashboard widgets.
4. **Department Head** — same resource pages, narrower scope; approve/review capability is present but role-specific landing pages are generic.
5. **Examination Officer** — examinations, monitoring, reports, publish/revoke are coherent; the numeric course filter is the weakest point.
6. **Instructor** — question bank and authoring are solid; **grading script navigation is broken** (AUD-02), which is the single worst usability defect in the system.
7. **Grader/Verifier** — the grading and result workspaces are where three of the four blocking defects land.
8. **Student** — the examination screen is well designed (timer, save state, conflict resolution, receipt); the exit confirmation is a native dialog and the submit panel drops focus.

Accessibility was **not** verified with a browser, keyboard walkthrough, screen reader, zoom/reflow or contrast measurement. Everything in §10 is source-level.

---

## 11. Automated test and build results

Executed on 2026-12-08 in this working folder, with no modifications.

### Backend — PASS

```
php artisan test   →  Tests: 214 passed (1835 assertions)   Duration: 58.71s   Exit: 0
Unit:    NativeMysqlTest, NormalizationContractTest
Feature: AcademicManagementTest, AccountsAndAccessTest, ApiContractTest,
         AttemptPresenterQueryCountTest, AuthenticationAdminE2ETest, AuthenticationTest,
         BatchEightWorkspaceTest, BatchElevenResultsWorkspaceTest, BatchFiveGradingTest,
         BatchFourDeliveryTest, BatchNineWorkspaceTest, BatchSevenRecoveryTest,
         BatchSixOperationsTest, BatchTenDeliveryWorkspaceTest, BatchThreeAuthoringTest,
         BatchTwelveReleaseTest, PasswordResetTest, SchemaIntegrityTest, ScopeAndAuditTest
Failed: 0    Skipped: 0    Risky/warnings: 0
```

The suite runs against the dedicated `wu_examination_test` database on the local MySQL 8.4 server (the harness refuses to run elsewhere).

### Frontend — tests PASS, quality gates FAIL

```
npm run test        →  128 passed (128) in 25 files   Duration 5.00s   Exit: 0
npm run type-check  →  5 errors (TS2349) in 3 files                     Exit: 2
npm run lint        →  1 error, 0 warnings                             Exit: 1
npm run build       →  exits 2 (build script runs type-check first)
```

Type errors:

```
src/pages/AttemptResultsPage.vue(65,22):  TS2349 This expression is not callable.
src/pages/GradingScriptPage.vue(56,22):   TS2349 This expression is not callable.
src/pages/GradingScriptPage.vue(59,47):   TS2349 This expression is not callable.
src/pages/ResultVersionPage.vue(78,22):   TS2349 This expression is not callable.
src/pages/ResultVersionPage.vue(81,78):   TS2349 This expression is not callable.
  Type '{ discard: () => boolean; pendingLeave: Ref<boolean>; confirmLeave; cancelLeave }'
  has no call signatures.
```

Lint error:

```
src/components/ConfirmDialog.vue
  48:23  error  'KeyboardEvent' is not defined  no-undef
```

Coverage gaps worth naming, given the high-risk workflows involved: there is **no test for `GradingScriptPage`, `AttemptResultsPage` or `ResultVersionPage`** (`GradeEditor.test.ts` covers only the mark form), which is exactly why a compile-breaking and runtime-breaking integration error reached the delivered tree. Grading and result *backend* coverage is excellent; grading and result *screen* coverage is effectively absent.

Test-quality observations: no skipped tests, no empty assertions, no `markTestSkipped`, and no test that merely asserts a route exists. The backend suite is unusually strong on negative cases (authority boundaries, stale writes, rollback-on-audit-failure).

---

## 12. Integration and regression results

### 12.1 Integration (static + automated)

Vue ↔ Laravel contracts match: the SPA calls the same paths, verbs and envelope shape (`success/message/data/meta.pagination`) that `ApiResponse` emits, and `src/types.ts` mirrors the presenter output. Auth/RBAC integration is coherent (route meta permissions mirrored by server checks; the client is a convenience layer, never the authority). Academic → examination → delivery → grading → result → reporting integration is exercised end to end by the feature suites, including audit and notification side effects.

### 12.2 Regression checklist from the brief

| Regression item | State |
| --- | --- |
| Grading N+1 optimisation (responses + grade revisions batch-loaded) | **Intact**, but does not cover `GradeBook::question()` in the same loop (AUD-05) |
| Performance indexes | **Intact** — both indexes present in `2026_12_06_203136`, `SchemaIntegrityTest` passes |
| Password reset backend + frontend | **Intact** — 10 backend tests pass; Forgot/Reset pages present |
| Guest route handling | **Intact** — `meta.guest`, safe redirect, `redirectGuestsTo` JSON for `api/*`; verified live (401 JSON with and without `Accept`) |
| `AttemptPresenter` query optimisation | **Intact** and test-protected (§9.1) |
| Student exam-start confirmation focus | **Intact** — `choose()` awaits `nextTick`, scrolls and focuses `#start-heading` |
| Announcement and access-page action error isolation | **Intact** — separate `actionError` refs, `role="alert"`, verification errors do not overwrite page errors |
| Pagination loading protection | **Intact** — `usePagedRows` early-returns on `refreshing`, generation-guarded |
| Notification unread accessibility | **Intact** — dot is `aria-hidden`, with `sr-only` "(Unread)" |
| Shared banner styling | **Partial** — classes exist, adoption incomplete (AUD-10) |
| Table header scope | **Partial** — 13 unscoped headers remain (AUD-07) |
| Localized date/time display | **Intact but hardcoded** — single `showTime()` helper, yet it appends `EAT` and parses `+03:00` rather than reading `EXAM_DISPLAY_TIMEZONE` (AUD-13) |
| Batch 12 async-state review fixes (autosave/submission/report generations) | **Intact** — `AttemptSession`, `auth` store and `ReportsPage` all carry generation guards; the review's own `draftGuard` refactor is what broke (AUD-02) |

**Net regression finding**: the Batch 12 corrective review introduced `draftGuard()` returning an object and updated three pages without updating their call sites or rendering the confirmation panel. That is a regression against the delivered revision and it is not covered by any test.

---

## 13. Environment limitations

1. **No seeded application database.** `GET /api/v1/ready` returns **HTTP 503 `NOT_READY`** against the development `.env`; health returns 200. The configured `wu_examination` database is not migrated/seeded on this machine. Consequently **no manual browser end-to-end workflow and no UAT session could be executed**. All workflow conclusions are code + automated-test based.
2. **No test accounts.** No administrator, instructor or student credentials exist in this environment. Creating them would require migrating and seeding a database, which this audit was instructed not to do.
3. **No accessibility tooling run.** No screen reader, no keyboard walkthrough, no axe/Lighthouse, no zoom/reflow, no contrast measurement. §10 is source-level only.
4. **No load or capacity test.** Only bounded synthetic probes exist in prior evidence. This audit ran none; no throughput, latency or soak claim is made.
5. **No hosting verification.** No TLS, DNS, Nginx/FPM, backup target or offsite retrieval was exercised. `GO_LIVE_STATUS.json` correctly keeps those as NOT_APPROVED.
6. **Platform differences.** Audited on Windows/Git Bash with PHP 8.5 CLI; prior evidence was produced on PHP 8.4/MySQL 8.4 Linux. The suite passes here, but this is not the university's target host.
7. `mysqldump`/`mysql` binaries are present on this machine, so recovery code could in principle run; it was not run (it requires a global manage grant and a disposable target).

---

## 14. Prioritised defect register

### AUD-01 — Critical — Client cannot be type-checked, linted or built

- **Requirement / module**: All client-delivered requirements; build pipeline.
- **Evidence**: `npm run type-check` exit 2 (5 × `TS2349` in `AttemptResultsPage.vue:65`, `GradingScriptPage.vue:56,59`, `ResultVersionPage.vue:78,81`); `npm run lint` exit 1 (`ConfirmDialog.vue:48:23 'KeyboardEvent' is not defined`); `npm run build` exit 2. Raw log: `docs/audit-evidence/test-client.log`.
- **Reproduce**: `cd combined/client && npm run type-check; npm run lint; npm run build`
- **Expected**: exit 0 for each, per `docs/implementation-status.md`.
- **Actual**: all three fail.
- **Impact**: the delivered source cannot produce a production bundle; `dist/` on disk is stale (19 source files newer than `dist/index.html`). Any deployment from source is blocked, and the build gate that would have caught AUD-02 is disabled.
- **Correction**: fix the five call sites and the `KeyboardEvent` global (or the lint config), then re-run all four gates.
- **Status (2026-12-08)**: **RESOLVED** — the three pages destructure the guard, `KeyboardEvent` is declared for lint, and `type-check`, `lint`, `test` (133/133) and `build` all exit 0. See §19.

### AUD-02 — Critical — Grading/result screens throw and trap the user

- **Requirement / module**: FR-23, FR-24, FR-25 (grading workspace, result workspace).
- **File**: `src/pages/GradingScriptPage.vue:28,56,59`, `src/pages/AttemptResultsPage.vue:32,65`, `src/pages/ResultVersionPage.vue:45,78,81`; against `src/lib/draftGuard.ts` (returns `{ discard, pendingLeave, confirmLeave, cancelLeave }`).
- **Evidence**: `const discard = draftGuard(...)` stores an **object**, then `if (!busy.value && discard())` invokes it. TypeScript reports this as `TS2349 "…has no call signatures"`. No `<ConfirmDialog>` (and no `pendingLeave` reference at all) exists in these three templates — `grep -rn pendingLeave --include=*.vue` returns nothing.
- **Reproduce**: open any grading script as an instructor, click "Reload script" or any question button in the question strip. In the browser console this is `TypeError: discard is not a function`, uncaught, and the action does not happen.
- **Expected**: reload and question switching work; leaving with unsaved marks opens an inline confirmation.
- **Actual**: (a) `reload()` and `select()` throw before doing anything; (b) `onBeforeRouteLeave` sets `pendingLeave` and returns `new Promise(resolve => resolveLeave = resolve)` that **no template can ever resolve**, so navigating away from a dirty script silently never completes.
- **Impact**: an instructor cannot move between questions in a script, cannot reload a script, and gets stuck on the page after any edit. This blocks the marking workflow (FR-23) and the reload paths of the result pages (FR-24/25). It also contradicts the Batch 12 review's claim that these flows were browser-verified.
- **Correction**: bind the object correctly (`const guard = draftGuard(...)` and `guard.discard()`), render `ConfirmDialog` with `v-if="guard.pendingLeave"` and `@confirm="guard.confirmLeave"`/`@cancel="guard.cancelLeave"`, and add a component test that asserts `select()` and `reload()` actually call the API.
- **Status (2026-12-08)**: **RESOLVED** — all three pages destructure the returned guard, render `ConfirmDialog` on `pendingLeave`, and resolve a blocked route-leave through `confirmLeave()`/`cancelLeave()`. New screen tests assert that the panel blocks the action, confirm discards, cancel preserves the open panel, and no request is sent while blocked. See §19.

### AUD-03 — High — 14 native `window.confirm()` calls remain, including the student exam exit

- **Requirement / module**: FR-19/FR-21 student delivery; cross-cutting UI consistency and accessibility.
- **Files**: `StudentAttemptPage.vue:100`, `AccountsPage.vue:69`, `AcademicResourcePage.vue:74`, `QuestionEditor.vue:23`, `ExaminationConfigurationPage.vue:82`, `ExaminationCreatePage.vue:19`, `ExaminationDetailPage.vue:58`, `QuestionBankPage.vue:211,241,247`, `StaffAttemptPage.vue:73`, plus `ConfirmDialog.vue:5` whose comment falsely claims replacement.
- **Evidence**: `grep -rn "window.confirm" src` → 14 matches (log in §10.1).
- **Reproduce**: on the student attempt page click any sidebar link while an attempt is in progress.
- **Expected**: an in-app, focus-managed confirmation matching the rest of the product.
- **Actual**: the browser's native dialog; text is browser-controlled, styling differs, and the "discard" path for unsaved account/resource forms is destructive with no shared pattern.
- **Impact**: accessibility non-conformance for a WCAG 2.1.2-style "no unexpected context change" expectation; inconsistent destructive-action experience across eight roles; the exit dialog is the last thing a student sees during an exam.
- **Correction**: route all 14 sites through the existing `ConfirmDialog`/`draftGuard` pattern already used elsewhere; fix the false comment.
- **Status (2026-12-08, Prompt 25)**: **RESOLVED.** No `window.confirm` call sites remain; the last native-style confirmation (question archive) is a `ConfirmDialog`. Browser-verified on the question bank: `role="alertdialog"`, accessible name *Archive question #1?*, focus on the heading, Escape cancels without an archive request. A source-scanning test (`src/lib/no-native-confirm.test.ts`) fails if a native call returns. See §20.

### AUD-04 — High — Documented verification results contradict observed results

- **Files**: `docs/implementation-status.md`, root `VALIDATION_SUMMARY.md`, `REVIEW_REPORT.md`, `docs/BATCH12_VERIFICATION.md`.
- **Evidence**: `implementation-status.md` states "TypeScript: ✅ No errors · ESLint: ✅ No errors, no warnings · Build: ✅ PASS" and "207 tests / 1766 assertions"; measured now: type-check 5 errors, lint 1 error, build fail, backend 214 tests / 1,835 assertions, frontend 128 tests. The root review report claims the grading/results browser journeys were executed (13 checks).
- **Expected**: recorded results match the shipped tree.
- **Actual**: the client quality gates fail and the grading screens throw.
- **Impact**: this is an assurance defect, not a runtime one: it means prior "verified" claims cannot be used as acceptance evidence, and a reviewer relying on them would sign off a build that cannot compile. It is the reason every claim in this audit was re-derived from execution rather than inherited.
- **Correction**: treat pre-existing verification documents as historical; re-run and re-record the gates after AUD-01/AUD-02 are fixed, and mark the affected rows as superseded.

### AUD-05 — Medium — Remaining N+1 in `GradingController::show()`

- **Requirement / module**: NFR performance; FR-23 display path.
- **File**: `app/Http/Controllers/Api/V1/GradingController.php` (loop over `$this->book->question(...)`), `app/Services/GradeBook.php::question()` (4 queries per call).
- **Evidence**: static inspection; `AttemptPresenterQueryCountTest` covers only `AttemptPresenter::live()`.
- **Reproduce**: `GET /api/v1/grading/attempts/{id}` on a 30-question paper and count queries — expected ≈ 4 × N + fixed.
- **Expected**: constant query count per script.
- **Impact**: ~120 extra round trips per script open at 30 questions; grading workspace slows linearly with paper size, on a shared campus database.
- **Correction**: batch `attempt_questions`/`examination_questions`/`question_versions`/`question_types` for the whole script (the presenter already loads most of this) and pass the map into the loop; add a query-count test alongside the existing XVP-01 one.
- **Status (2026-12-08, Prompt 25)**: **RESOLVED.** Root cause: the responses/grade-revision batches were already loaded, but the pinned identity (`GradeBook::question()`) and the matching grading-method lookup were still issued per question inside `GradingController::show()`. `GradeBook::questions()` now loads all identities in five queries and the controller reads `grading_mode` from that map; write paths still use the single-row `question()` under its own lock. Measured on `wu_examination_uat` conditions: **75 queries (5 questions, UAT) → 60 queries at 5 questions and 60 at 15 questions** — constant, and below the recorded baseline. The remaining fixed cost is the four capability checks, each resolving its own authorization scope (25 queries); authorization was deliberately not changed. See §20.

### AUD-06 — Medium — Per-row N+1 on the student published-results list

- **File**: `app/Http/Controllers/Api/V1/StudentResultController.php::present()`.
- **Evidence**: `present()` is called for each row in `index()` and performs a publication count, attempt/revision/examination lookups and a full `ResultMath::forVersion()` (itself 2 + 2 + N queries).
- **Impact**: ~20 × (6 + N) queries for a 20-row page; grows with the number of questions in each paper.
- **Correction**: batch the publication/count lookups and either cache or defer the maths per row; or present a slimmer list DTO and load detail on demand.
- **Status (2026-12-08, Prompt 25)**: **RESOLVED.** Root cause: `present()` ran a publication count, three identity lookups and the full `ResultMath::forVersion()` for every row. The list query now joins the attempt, revision and examination rows; publication integrity is one grouped count; `ResultMath::forVersions()` loads metadata, inputs, expected paper coverage and bands once, and the student projection skips the staff-only current-grade read (`source_grades_current` was already stripped). Validation and arithmetic are unchanged. Measured: **14–17 queries (one row, UAT) → 11 queries for one row and 11 for two rows**. See §20.

### AUD-07 — Medium — 13 table headers lack `scope="col"`

- **Files**: `AttemptMonitorDetailPage.vue` (6), `AuditPage.vue` (4), `ExaminationConfigurationPage.vue` (3).
- **Evidence**: `grep -rn "<th class" pages/*.vue | grep -v "scope="` → 13.
- **Impact**: screen-reader users lose column association in the monitoring, audit and grading-band tables — three tables used by the auditor and officer roles.
- **Correction**: add `scope="col"` (the other five tables already do).
- **Status (2026-12-08, Prompt 25)**: **RESOLVED.** All 13 headers now carry `scope="col"`; the grading-band table also has an `sr-only` caption. Sorting, filtering, pagination and responsive `overflow-x-auto` wrappers are untouched. Not yet verified with screen-reader software (§20 limitations).

### AUD-08 — Medium — Course filtering requires raw numeric IDs

- **Files**: `ExaminationsPage.vue:71`, `QuestionBankPage.vue:373`, plus raw `#id` rendering at `ExaminationsPage.vue:94` and `QuestionBankPage.vue:420`.
- **Evidence**: `<label for="examination-course">Course ID</label><input type="number" …>`; lists display `Offering #{{ exam.course_offering_id }}` and `Category #{{ q.question_category_id }}`.
- **Expected**: choose a course by code/title from the courses the user can see.
- **Actual**: staff must know and type an internal database ID.
- **Impact**: instructors and officers cannot realistically filter; wrong IDs silently return empty lists, which reads as "no examinations".
- **Correction**: replace with the existing `ReferencePicker` component bound to `/api/v1/courses`, and render course code/title instead of IDs.
- **Status (2026-12-08, Prompt 25)**: **RESOLVED.** `QuestionBankPage` was the remaining numeric field; `ExaminationsPage` had already been migrated. Browser-verified on the question bank: label *Filter by course*, a `select` with `Select a record` / `CS301 · Database Systems (#1)`, no `type="number"` input, and Apply sends `page=1&per_page=20&course_id=1`. Course lists still come from the authorized `/courses` endpoint under `courses.view`. See §20.

### AUD-09 — Medium — Student submit-confirmation panel does not manage focus

- **File**: `StudentAttemptPage.vue` (`confirm = true` on "Finish examination"; panel is `v-if="confirm && !session.submissionUncertain"`).
- **Evidence**: the panel has `aria-labelledby="submit-heading"` but the heading has no `tabindex="-1"`, and nothing moves focus on open; there is no Escape handler.
- **Expected**: focus moves into the confirmation, Escape returns to "Finish examination".
- **Actual**: focus stays on the now-hidden trigger; a keyboard user lands at the top of the document.
- **Impact**: the highest-stakes action in the student journey is the least keyboard-accessible one. Compare the start confirmation, which correctly focuses its heading.
- **Correction**: reuse `ConfirmDialog` (which already focuses its heading and handles Escape) instead of a bespoke panel.
- **Status (2026-12-08, Prompt 25)**: **RESOLVED.** The bespoke panel is replaced by `ConfirmDialog` with the entered-count message, `busy` on save/submit and `confirmDisabled` while refreshing, offline, at the deadline or in error; `submit()` also ignores re-entry while a submission is in flight. `ConfirmDialog` now restores focus to the opening control on close. Component tests cover heading focus/naming, Escape, disabled confirm, disabled-while-busy and focus restoration; the archive dialog was exercised in the real browser with the same component. The student submit panel itself was not re-opened in the browser because the verified attempt is already submitted and the paper's attempt limit is exhausted (see §20 limitations).

### AUD-10 — Low — Feedback banners are only partially unified

- **Evidence**: `.banner-success/.banner-error/.banner-warn` defined in `style.css`, used 9 times; `LoginPage`, `ForgotPasswordPage`, `ResetPasswordPage` and several inline panels still use ad-hoc `border-red-200 bg-red-50` markup.
- **Impact**: visual inconsistency for the same semantic event across roles; error text styling diverges between auth and workspace screens.
- **Correction**: adopt the three classes everywhere, including the three auth pages.

### AUD-11 — Low — Tab-like controls lack arrow-key navigation

- **Files**: `QuestionBankPage.vue` (Questions/Categories), `ExaminationConfigurationPage.vue`, `ExaminationDetailPage.vue` — `aria-pressed` toggle buttons, no `role="tablist"`, no roving `tabindex`.
- **Impact**: acceptable for screen readers (state is exposed), but power users expect arrow keys; and `aria-pressed` on what behave like tabs is semantically ambiguous.
- **Correction**: either keep them as pressed buttons and document it, or implement the full tablist pattern with arrow keys.

### AUD-12 — Low — Mobile navigation has no focus trap

- **File**: `App.vue` — the drawer uses `inert` when closed (good) and an overlay to close, but Tab can leave the open drawer into the page behind it. This is documented as TASK-05 "NOT STARTED" in `implementation-status.md`.
- **Correction**: trap focus while open and restore it to the toggle on close.

### AUD-13 — Low — Display timezone is hardcoded in the client

- **File**: `src/lib/examinations.ts` (`localTime` parses `+03:00`; `showTime` appends `" EAT"`).
- **Evidence**: backend exposes `config('examination.display_timezone')` (`EXAM_DISPLAY_TIMEZONE`, default `Africa/Addis_Ababa`); the SPA never reads it.
- **Impact**: correct for the current deployment, wrong the moment the university changes the configured zone or the client runs outside EAT semantics; a single hardcoded offset also cannot express a DST zone.
- **Correction**: return the display timezone from `/auth/me` or a config endpoint and format with `Intl.DateTimeFormat`.

### AUD-14 — Low — Forgot-password throttles per email only

- **File**: `AuthController::forgotPassword()` — `RateLimiter` key `forgot-password:{email}`.
- **Impact**: a third party can consume a victim's 3/min quota and briefly deny a legitimate reset. No enumeration is possible (identical responses), so this is nuisance-level.
- **Correction**: add a per-IP limiter alongside the per-email one.

### AUD-15 — Medium — No seeded environment, so manual workflow verification is blocked

- **Evidence**: `GET /api/v1/ready` → `503 NOT_READY` on this machine; `/health` → 200; unauthenticated `/api/v1/users` and `/api/v1/student/results` → 401 JSON (correct).
- **Impact**: not a product defect, but it means workflow steps 1–11 in §6 are test-verified only, and UAT cannot start here without a migrated, seeded, non-production database.
- **Correction**: provision an isolated UAT database (`php artisan migrate --seed`, `exam:verify`, `exam:create-admin`) and record it as the UAT fixture.
- **Status (2026-12-08)**: **RESOLVED** — `wu_examination_uat` migrated and seeded, `exam:verify` PASS, one global administrator provisioned, `/ready` 200, cookie login 200, authenticated `/users` 200, anonymous 401. See `UAT_ENVIRONMENT.md` and §19.

---

## 15. Risk assessment

| Risk | Likelihood | Impact | Exposure |
| --- | --- | --- | --- |
| A grader hits the `TypeError` during marking and cannot finish | Certain (deterministic) | High — marking stalls mid-session | Every grading session |
| A grader/verifier is trapped on a dirty page | High | High — work lost or page abandoned | Every unsaved edit |
| A build from source is attempted and fails | Certain | High — release blocked | Any deployment |
| A student mis-clicks "leave" and loses unsaved work through a native dialog | Medium | Medium — answers lost (only acknowledged saves survive, correctly) | Student exam sessions |
| Screen-reader/keyboard users cannot use monitoring/audit tables | Medium | Medium — compliance and equity | Auditor, officer roles |
| Staff cannot filter by course | High | Medium — usability, wrong conclusions about "no exams" | Instructor, officer |
| Grading script loads slowly at scale | Medium | Medium | Large papers |
| Deployed build silently lags source (`dist/` stale by 19 files) | High if not rebuilt | High — running old code | Deployment |

Backend data integrity, authorization and grading-policy risk are **low**: those areas are locked, constrained and heavily tested.

---

## 16. Production readiness assessment

| Dimension | Assessment | Basis |
| --- | --- | --- |
| Backend correctness | Ready (isolated QA) | 214 passing tests, 1,835 assertions, live 200/401/503 behaviour |
| Backend security | Ready (isolated QA) | §8; no critical/high finding |
| Database integrity | Ready | §7; FKs, CHECKs, uniques, no cascade deletion |
| Frontend buildability | Ready (re-verified 2026-12-08) | §19 — all four gates exit 0, `dist/` rebuilt |
| Frontend grading workflows | Ready for UAT (re-verified 2026-12-08) | AUD-02 resolved; new screen tests |
| Accessibility | Not ready / unverified | AUD-03, AUD-07, AUD-09; no AT testing |
| Performance | Unverified | No load test; AUD-05/06 |
| Operations (TLS, backup target, monitoring) | Not approved | `GO_LIVE_STATUS.json` external gates unchanged |
| University UAT | Fixture ready, not executed | `wu_examination_uat` + administrator (AUD-15 resolved); manual run still pending |

**Not ready for production.** The gap is not architectural — the backend and data model are in good shape — but the client cannot be built from source, the grading screens throw, and no runnable environment exists for institutional testing.

---

## 17. Recommended remediation sequence

Ordered by blocking value, smallest change first. No remediation was performed in this audit.

1. **Fix AUD-02** (grading `draftGuard` contract + render `ConfirmDialog` in three pages). One file each, plus a component test. *Unblocks grader/verifier UAT.*
2. **Fix AUD-01** (five call sites + `KeyboardEvent` global/lint config). Re-run `type-check`, `lint`, `test`, `build`, and rebuild `dist/`. *Restores the build gate that should have caught #1.*
3. **Provision the UAT environment** (AUD-15): migrate, seed, verify, create admin and representative accounts; confirm `/ready` = 200.
4. **Add screen-level tests** for `GradingScriptPage`, `AttemptResultsPage`, `ResultVersionPage` — question switching, reload, calc/publish/revoke branching, and the leave-guard. This is the missing coverage that let AUD-02 through.
5. **Replace the 14 `window.confirm()` sites** with `ConfirmDialog`, starting with the student exit (AUD-03) and the student submit panel focus (AUD-09).
6. **Course selection** by code/title instead of numeric IDs (AUD-08) in Examinations and Question Bank.
7. **`scope="col"` on 13 headers** (AUD-07) and banner unification (AUD-10) — mechanical, low risk.
8. **Performance**: batch `GradeBook::question()` in `GradingController::show()` (AUD-05) with a query-count test; revisit the student results list (AUD-06).
9. **Hardening/polish**: mobile focus trap (AUD-12), arrow-key tabs (AUD-11), configurable display timezone (AUD-13), per-IP forgot-password limit (AUD-14).
10. **Re-record evidence** (§AUD-04): update the verification documents with freshly measured numbers, and mark superseded claims. Then run representative accessibility and capacity work, and only then approach UAT.

---

## 18. Evidence and verification details

### Commands executed

```bash
# Backend (unchanged suite, dedicated test database)
cd combined/server && php artisan test --no-ansi
# → 214 passed (1835 assertions), 58.71s, exit 0

# Frontend
cd combined/client && npm run test        # → 128 passed (25 files), exit 0
npm run type-check                        # → 5 × TS2349, exit 2
npm run lint                              # → 1 error (no-undef), exit 1
npm run build                             # → exit 2 (build runs type-check first)

# Runtime observation
cd combined/server && php artisan serve --host=127.0.0.1 --port=8011
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8011/api/v1/health      # 200
curl -s http://127.0.0.1:8011/api/v1/ready                                       # 503 NOT_READY
curl -s -H "Accept: application/json" http://127.0.0.1:8011/api/v1/users         # 401 UNAUTHENTICATED
curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8011/api/v1/student/results  # 401
# server stopped afterwards
```

### Static evidence anchors

| Claim | Anchor |
| --- | --- |
| `draftGuard` returns an object | `src/lib/draftGuard.ts` return statement |
| Three pages call it as a function | `GradingScriptPage.vue:56,59`; `AttemptResultsPage.vue:65`; `ResultVersionPage.vue:78,81` |
| No confirmation panel on those pages | `grep -rn pendingLeave --include=*.vue` → 0 matches |
| 14 native confirms | `grep -rn "window.confirm" src` → 14 |
| 13 unscoped headers | `grep -rn "<th class" pages/*.vue \| grep -v "scope="` → 13 |
| Stale bundle | 19 files under `src/` newer than `dist/index.html` |
| `GradeBook::question()` = 4 queries | `app/Services/GradeBook.php`, method body |
| XVP-01 fix present | `app/Services/AttemptPresenter.php::live()` batch blocks |
| Keys gated separately | `GradingWorkspace::scriptHints()` → `question_bank.keys` |
| Append-only audit | `routes/api.php` has only `GET /audit-logs*` |

### Raw logs retained

- `docs/audit-evidence/test-backend.log` — full PHPUnit output (214 PASS lines, final totals, exit code).
- `docs/audit-evidence/test-client.log` — Vitest totals plus the failing `type-check`, `lint` and `build` output.

### Explicitly not verified

- Any manual browser workflow (no seeded database, no accounts).
- Any accessibility conformance claim (no AT, no keyboard walkthrough, no contrast measurement).
- Any capacity, latency or soak behaviour.
- TLS/DNS/Nginx/FPM, backup targets, offsite retrieval, RPO/RTO.
- The university's academic policies and grading rules — the audit verified that the implementation *applies* its configured rules exactly, not that those rules are the university's.

---

## Verdict

**NOT READY FOR UAT.**
The backend is test-verified and internally sound, but the client cannot be built from source (type-check, lint and build all fail) and the grading/result screens throw a `TypeError` on question switching and reload, with an unresolvable navigation promise for unsaved work. Two of the eight actors — instructor and grader/verifier — cannot complete their core workflow reliably, which is precisely what UAT must exercise. No seeded environment or accounts exist here to run that UAT either.

**NOT READY FOR PRODUCTION.**
Beyond the blockers above, the client `dist/` bundle is stale relative to 19 source files, accessibility remains source-level-only and unverified, capacity is unmeasured, and every external gate in `GO_LIVE_STATUS.json` (hosting/TLS, capacity, recovery, accessibility/device, university UAT, operations) remains NOT_APPROVED.

The remediation path is short and concrete (§17, items 1–4). Fixing `draftGuard` usage and the five TypeScript errors, adding the three missing screen tests and provisioning a seeded UAT database would move this system to *conditionally ready for UAT* without touching architecture, schema, grading policy or any backend rule.

---

## 19. Remediation update (2026-12-08)

Executed after the audit was reviewed. Scope: AUD-01, AUD-02, AUD-15 and the screen coverage from §17 items 1–4. No schema, grading rule, authorization rule, backend controller, migration or seeder was changed.

### Code changes

| File | Change |
| --- | --- |
| `client/src/pages/GradingScriptPage.vue` | Destructures `discard`/`pendingLeave`/`confirmLeave`/`cancelLeave`; renders `ConfirmDialog` for `pendingLeave`; reload and question switching run only when `discard()` allows them. |
| `client/src/pages/AttemptResultsPage.vue` | Same contract; a pending calculation now blocks reload/pagination behind the inline panel. |
| `client/src/pages/ResultVersionPage.vue` | Same contract; a second workflow action while a draft is open is blocked behind the panel instead of silently replacing the draft. |
| `client/src/pages/AccountsPage.vue` | **The missing panel**: `discard()` already set `pendingDiscard`, but no template rendered it, so Close/navigation with unsaved account or password edits did nothing. `ConfirmDialog` is now rendered and the route-leave promise is resolved by confirm/cancel instead of never resolving. |
| `client/eslint.config.js` | Declares the `KeyboardEvent` DOM global (matching the existing `BeforeUnloadEvent`/`HTMLElement` entries) so the type annotation is not `no-undef`. |
| `client/src/components/ConfirmDialog.vue` | Corrected its header comment: it is the in-app confirmation pattern, not a replacement for every remaining `window.confirm()` (AUD-03 still open). |

`window.confirm()` was **not** removed from the remaining screens; AUD-03 remains open.

### New and updated tests

- `GradingScriptPage.test.ts` (new, 2 tests): reload with an open automatic-grading confirmation shows *Discard unsaved grading work?*, confirm closes it without a second `GET`, cancel keeps the confirmation and the script.
- `AttemptResultsPage.test.ts` (new, 2 tests): reload with a pending calculation shows *Discard unsaved workflow action?*, confirm closes it with no extra `GET` and no `POST`, cancel keeps the calculation panel.
- `ResultVersionPage.test.ts` (extended): its `draftGuard` mock returned a function, so all four returned members were `undefined` (`discard is not a function`, 3 failing tests). The mock now has the real object shape, and a new test asserts a second action is blocked behind the panel and cancel preserves the typed review comment.

### Gates re-run on the current tree

```bash
cd combined/client
npm run type-check   # exit 0
npm run lint         # exit 0
npm run test         # 133 passed (27 files), exit 0
npm run build        # exit 0, dist/ rebuilt from this source
```

Backend source was not modified; its last run remains 214 passed / 1,835 assertions.

### Environment

`wu_examination_uat` was created (no existing schema touched), migrated, seeded and verified, and one global administrator was provisioned. `/api/v1/health` 200, `/api/v1/ready` 200, CSRF 204, login 200, authenticated `/api/v1/users` 200, anonymous 401. Details and credential location: `UAT_ENVIRONMENT.md`. §13 items 1–2 no longer apply.

### Revised verdict

**READY FOR UAT (grading and result screens). NOT READY FOR PRODUCTION.**
The two blockers and the environment gap are closed, and those screens now have the coverage that let AUD-02 through. Still open: AUD-03 (14 native `window.confirm` sites), AUD-05/06 (N+1), AUD-07 (header scope), AUD-09 (student submit focus), AUD-11/12/13/14, no accessibility or capacity evidence, and every external gate in `GO_LIVE_STATUS.json`. The manual workflow run has not been executed; a working fixture now exists for it.

> **Superseded by §20 (2026-12-08):** AUD-03, AUD-05, AUD-06, AUD-07, AUD-08, AUD-09 and UAT-OBS-01 are fixed and measured there. The “still open” list above describes the state at the end of §19 only.

---

## 20. Defect remediation and performance (Prompt 25, 2026-12-08)

Executed against the UAT baseline recorded in `21-real-browser-uat-results.md`. Scope was limited to the confirmed findings: AUD-03, AUD-05, AUD-06, AUD-07, AUD-08, AUD-09 and UAT-OBS-01. No rebuild, reseed, migration, schema change, grading or academic-policy change, role/permission change or SQL write was made.

**Baseline re-verified after the work (read-only queries on `wu_examination_uat`):** attempt 1 still `submitted` at `2026-12-08 14:07:16`, six grade revisions including response 4 revision 1 `0.5000` → revision 2 `0.7500`, exactly one result version (v1) in `published`, and one non-revoked publication. The verified examination, attempt, grading history and published result are intact.

### 20.1 Root causes, fixes and files

| ID | Root cause | Fix | Files |
| --- | --- | --- | --- |
| AUD-05 | `GradingController::show()` had already batched responses and grade revisions, but still called `GradeBook::question()` (4 queries) and a matching-settings lookup once per question. | `GradeBook::questions()` loads attempt questions, paper questions, versions, types and matching methods in 5 fixed queries and validates the same pinned snapshot; the controller reads identity and `grading_mode` from that map. Single-row `question()` is untouched for supervised writes. | `app/Services/GradeBook.php`, `app/Http/Controllers/Api/V1/GradingController.php` |
| AUD-06 | `StudentResultController::present()` ran a publication count, three identity lookups and a complete `ResultMath::forVersion()` for every row. | The list query joins the attempt, revision and examination rows; publication integrity is one grouped count; `ResultMath::forVersions()` loads metadata, inputs, expected paper coverage and bands once and reuses the same `compute()` validation as `forVersion()`; the student projection skips the staff-only current-grade read it would strip anyway. | `app/Services/ResultMath.php`, `app/Http/Controllers/Api/V1/StudentResultController.php` |
| AUD-09 | The submit panel was bespoke: heading without `tabindex`, no focus move, no Escape, no focus return, and only `session.saving/submitting` disabled its buttons. | The panel is `ConfirmDialog` (named `alertdialog`, heading focused, Escape cancels, focus restored on close) with `confirmDisabled` for refreshing/offline/deadline/error; `submit()` ignores re-entry while a submission is in flight. `ConfirmDialog` gained focus restoration and the `confirmDisabled` prop. | `client/src/components/ConfirmDialog.vue`, `client/src/pages/StudentAttemptPage.vue` |
| AUD-03 | No native calls remained, but the question archive still used a hand-rolled `role="alert"` panel without focus management, and one banner paragraph was duplicated. | Archive uses `ConfirmDialog` (`Archive question #n?`, danger, busy); duplicate markup removed. A source-scanning test fails if `window.confirm(` returns to `src`. | `client/src/pages/QuestionBankPage.vue`, `client/src/lib/no-native-confirm.test.ts` |
| AUD-07 | 13 `<th>` elements lacked header scope. | `scope="col"` on all 13; `sr-only` caption for the grading-band table. No markup, sorting, filtering or pagination behaviour changed; tables remain inside `overflow-x-auto`. | `client/src/pages/AttemptMonitorDetailPage.vue`, `AuditPage.vue`, `ExaminationConfigurationPage.vue` |
| AUD-08 | The question-bank course filter was a raw numeric ID input. (`ExaminationsPage` had already been migrated.) | `ReferencePicker` bound to `/courses` under `courses.view`; label *Filter by course*; `course` holds a numeric id and still sends `course_id`. | `client/src/pages/QuestionBankPage.vue` |
| UAT-OBS-01 | The API derives `latest_revision` from the database on every request, so the server was never stale. The SPA fetched the list once on mount and had no invalidation, so a revision published by another officer or tab kept the rendered `in_review` label; returning to the list did remount and refetch. | The list silently revalidates on `focus`/`visibilitychange`, repeating the last applied query rather than half-typed filter text, and skips work while the tab is hidden. Generation guards still discard stale responses. | `client/src/pages/ExaminationsPage.vue` |

### 20.2 Measurements

Grading script (`GET /api/v1/grading/attempts/{id}`), query log, same fixture and session as the UAT measurement:

| Paper size | Before (UAT) | After (measured) |
| --- | --- | --- |
| 5 questions | 75 | **60** |
| 15 questions | not measured on the old build; the removed loop cost 5 queries per question | **60** |

Student published-results list (`GET /api/v1/student/results`):

| Rows | Before (UAT) | After (measured) |
| --- | --- | --- |
| 1 | 14–17 | **11** |
| 2 | not measured on the old build (per-row design) | **11** |

The remaining grading-script cost is fixed, not per-question: four capability checks each resolve their own authorization scope (25 queries), plus the batched presenter and identity reads. Authorization resolution was deliberately left unchanged because it encodes the verified role matrix.

### 20.3 Tests executed

```bash
cd combined/server
php artisan test                 # 218 passed (1,951 assertions), exit 0   (was 214 / 1,835)

cd combined/client
npm run test                     # 144 passed (30 files), exit 0          (was 133 / 27)
npm run type-check               # exit 0
npm run lint                     # exit 0
npm run build                    # exit 0, dist/ rebuilt from this source
```

New regression coverage:

- `GradingScriptQueryCountTest` — 5- and 15-question scripts cost the same, below the 75 baseline; identity fields, expected revision and `grading_mode` still correct.
- `StudentResultsQueryCountTest` — one and two published rows cost the same, below the 14 baseline; published DTO shape and totals unchanged.
- `ConfirmDialog.test.ts` — heading focus and accessible name, Escape, confirm-disabled with cancel available, both disabled while busy, focus restoration, listener cleanup.
- `ExaminationsPage.test.ts` — server status rendered, focus revalidation updates `in_review` → `published`, revalidation repeats applied filters, listener removed on unmount.
- `no-native-confirm.test.ts` — fails if a native `window.confirm` call returns.

Existing lifecycle tests (`BatchFiveGradingTest`, `BatchElevenResultsWorkspaceTest`, `AttemptPresenterQueryCountTest`) still pass, so partial credit, manual marks, corrections, review independence, publication and the attempt presenter behaviour are unchanged.

### 20.4 Browser checks on the live UAT SPA

Run in an incognito session against `localhost:5173` / `wu_examination_uat`, with a one-time credential file deleted immediately after sign-in:

- Question bank: filter is a `SELECT` labelled *Filter by course* with `CS301 · Database Systems (#1)`; no numeric input; Apply filters issues `page=1&per_page=20&course_id=1` and returns the scoped rows.
- Archive confirmation: `role="alertdialog"`, accessible name *Archive question #1?*, focus on `confirm-title-…`; Escape closes it with no archive request. Focus restoration to the trigger relies on a real click focusing the button; the automated click did not focus it, so that specific step is covered by the component test.
- Examinations list: shows `Revision 1 · published`; a visibility change on a visible tab issues a fresh `GET /api/v1/examinations` (the automation tab was backgrounded, so the visible-tab path was emulated by overriding `document.hidden`).
- Not driven in the browser: the student submit panel itself — the verified attempt is already submitted and the paper's attempt limit is exhausted, and creating another attempt or paper would add data to the protected baseline. Its behaviour is covered by the `ConfirmDialog` tests, and the same component was exercised live on the archive dialog.

### 20.5 Remaining limitations

- Grading-script authorization scope resolution (25 queries for four capability checks) is unchanged by design; it is fixed, not per-row.
- Before-numbers for 15-question scripts and multi-row result lists were not measured on the old build; the “after” side is a constant-count regression test, so growth is prevented even though the old curve is only derived.
- Screen-reader association of the newly scoped headers was not tested with assistive technology; only the markup was verified.
- No load, soak or capacity test was run.
- Unchanged and still open: AUD-10 (banner unification), AUD-11–AUD-14, the attempt void/incident path (UAT-BLK-01), backup/restore and every external gate in `GO_LIVE_STATUS.json`.

### 20.6 Revised verdict

**REMEDIATED DEFECTS VERIFIED. READY FOR UAT. NOT READY FOR PRODUCTION.**
The seven confirmed findings are fixed with measured evidence and regression tests, and the verified UAT records are untouched. Production readiness is unchanged: no capacity, accessibility-assistive or disaster-recovery evidence exists, and the open items above remain.

## 21. Final technical assurance (Prompt 26, 2026-12-08)

Scope: final verification of the existing Batch 12 source against the isolated UAT fixture `wu_examination_uat` and the dedicated test database `wu_examination_test`. No rebuild, reseed, schema change, grading-policy change, authorization change or SQL write to the verified baseline was made. Controlled throwaway papers/attempts created during this phase are recorded below and do not alter attempt 1, its six grade revisions, result version 1 or its publication.

### 21.1 Security assurance results

Evidence: `docs/audit-evidence/security-probe.mjs`, `security-result.json`, `security-retest.mjs` (118 checks; 110 PASS on the first run; the 8 apparent failures were re-tested and resolved as test artifacts or documented hardening items).

| Area | Endpoint/feature | Role | Expected | Actual | Evidence |
| --- | --- | --- | --- | --- | --- |
| Authentication | `POST /api/v1/auth/login` for 8 UAT accounts | all proposal roles | 200 | 200 | security probe |
| Authentication | anonymous `/users`, `/student/results`, `/examinations`, `/audit-logs` | anonymous | 401 | 401 | security probe |
| Session hardening | valid cookie plus `Authorization: Bearer` header | any | 401 | 401 | `RequireBrowserSession` |
| RBAC | 77 role/endpoint combinations | all 8 roles | documented allow/deny | matched | security probe |
| CSRF | login from a genuinely foreign origin and referer | anonymous | 419 | 419 | retest |
| IDOR / scope | cross-user and cross-course reads/writes | student, instructor, officer | deny or scope | deny/scope | tests + probe |
| Confidentiality | student delivery DTO | student | no keys/metadata | no keys/metadata | BatchFour tests |
| Rate limiting | forgot-password per email | anonymous | 3/min then 429 | 429 on the 4th | retest |
| Injection | injection-shaped audit search | auditor | 200, parameterised, no 500 | 200, same page | retest |
| Headers | `X-Powered-By` | all | absent | `PHP/8.5.0` | probe (low) |
| Info exposure | `/health`, `/ready` | anonymous | status only by policy | status payload plus request id | probe; existing tests assert no secret leakage |

Open security hardening items: AUD-14 (per-IP forgot-password limit) remains open; `X-Powered-By` suppression is not configured in this environment. No authentication bypass, authorization bypass, IDOR, SQL injection, CSRF bypass or answer-key leak was found.

### 21.2 Accessibility results

Evidence: source inspection, `ConfirmDialog.test.ts`, live browser checks in `20 §20.4`, and mobile-drawer source inspection.

| Workflow | Result | Evidence |
| --- | --- | --- |
| Login and auth pages | Semantic forms and labels present; auth banners still hand-rolled (AUD-10) | source |
| Submission confirmation | `ConfirmDialog` is an `alertdialog`, heading receives focus, Escape cancels, focus is restored on close, confirm can be disabled while cancel remains available | `ConfirmDialog.vue`, component tests, `§20.4` |
| Archive confirmation | Same component exercised live; `role="alertdialog"`, accessible name `Archive question #1?`, focus on heading, Escape closes with no archive request | browser check |
| Table headers | 13 headers now have `scope="col"` plus an `sr-only` caption for the grading-band table | `§20` |
| Mobile navigation | Drawer uses `inert` when closed and an overlay; Tab is not trapped while open (AUD-12, documented TASK-05 not started) | `App.vue` |
| Tab-like controls | `aria-pressed` toggles are keyboard operable but have no arrow-key roving (AUD-11) | source |
| Screen-reader verification | Not executed with assistive technology | not verified |
| Color contrast / zoom / reflow | Not measured with tooling | not verified |

Accessibility verdict: keyboard and focus-management improvements from Prompt 25 are verified; full WCAG compliance is not claimed.

### 21.3 Performance and query measurements

Evidence: `GradingScriptQueryCountTest`, `StudentResultsQueryCountTest`, `latency-result.json`.

| Measurement | Before | After | Status |
| --- | --- | --- | --- |
| Grading script, 5 questions | 75 queries | 60 queries | measured |
| Grading script, 15 questions | not measured on old build | 60 queries | constant count |
| Student published results, 1 row | 14-17 queries | 11 queries | measured |
| Student published results, 2 rows | not measured on old build | 11 queries | constant count |

Single-user response-time samples (15 requests per endpoint, UAT data, localhost):

| Endpoint | P50 ms | P95 ms | P99 ms | Statuses |
| --- | --- | --- | --- | --- |
| examination list | 31.6 | 44.3 | 44.3 | 200 |
| grading script (5 q) | 49.3 | 52.0 | 52.0 | 200 |
| result workspace | 49.5 | 53.9 | 53.9 | 200 |
| student results (1 row) | 32.6 | 41.9 | 41.9 | 200 |
| attempt delivery payload | 30.8 | 43.9 | 43.9 | 200 |
| student schedule | 32.2 | 45.3 | 45.3 | 200 |
| monitoring list | 30.5 | 36.8 | 36.8 | 200 |
| attempt monitor detail | 33.9 | 50.4 | 50.4 | 200 |
| results report | 32.0 | 37.6 | 37.6 | 429 (rate limited) |
| audit list | 31.5 | 49.2 | 49.2 | 200 |

The remaining 60-query grading cost is fixed and includes four authorization-scope resolutions (25 queries); it was deliberately left unchanged because it encodes the verified role matrix.

### 21.4 Concurrency and load test results

Evidence: `load-result.json`, executed only against `wu_examination_uat` on the local workstation.

| Scenario | Clients | Requests | Wall time | Throughput | P50 ms | P95 ms | P99 ms | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 50 concurrent authenticated reads | 6 | 50 | 1630 ms | 30.7 rps | 928 | 1563 | 1626 | 50/50 HTTP 200 |
| 100 concurrent authenticated reads | 6 | 100 | 3079 ms | 32.5 rps | 1543 | 2940 | 3070 | 100/100 HTTP 200 |
| 100 health checks | 6 | 100 | 720 ms | - | - | - | - | 100/100 HTTP 200 |

No 500-candidate load was executed; the local workstation and single MySQL instance cannot safely support it. No autosave or submission failures were measured in this run because it used read-only endpoints. The 500-candidate target remains unverified and must be run in a staging environment with production-equivalent resources.

### 21.5 Backup and restore results

Evidence: `backup_runs`, `restore-cmp.txt`, `uat-cmp.txt`, `DatabaseRecovery`, `DatabaseBackup`, `DatabaseRestoreIsolated`.

| Step | Result |
| --- | --- |
| Create UAT backup | succeeded; operation recorded in `backup_runs` |
| Backup artifact and integrity | verified by the application's native backup path |
| Restore into isolated test database | succeeded; operation recorded in `backup_runs` |
| Critical record comparison | attempt 1 still `submitted` at `2026-12-08 14:07:16`; six grade revisions including response 4 revision 1 `0.5000` -> revision 2 `0.7500`; one published result version v1; one non-revoked publication |
| Grade revision history | preserved exactly |
| Published result consistency | preserved exactly |
| Restoration time | recorded in `backup_runs` (`started_at`/`completed_at`) |
| Active UAT database | not overwritten |

`exam:verify-deployment` reports `native_dump_binary` and `native_client_binary` as failed on this Windows host because its `executable()` helper checks for the extensionless names `mysqldump` and `mysql`, while the installed binaries are `mysqldump.exe` and `mysql.exe`. The native backup and restore commands themselves succeeded through `proc_open`, so this is a readiness-check limitation rather than a recovery failure.

### 21.6 Full regression test results

| Suite | Result |
| --- | --- |
| Backend `php artisan test` | 218 passed, 1951 assertions, exit 0 |
| Frontend `npm run test` | 144 passed, 30 files, exit 0 |
| Frontend `npm run type-check` | exit 0 |
| Frontend `npm run lint` | exit 0 |
| Frontend `npm run build` | exit 0, `dist/` rebuilt |

Prompt 25 fixes verified intact: grading query optimization, student results query optimization, accessible submission dialog, no native `window.confirm`, table header scope, `ReferencePicker` course filter, and examination-list revalidation. New regression coverage from Prompt 25 remains present and passing.

### 21.7 Operational readiness assessment

Code-level readiness:
- Sanctum cookie/CSRF configuration, explicit CORS origins, stateful domains and session security settings are configured for the documented localhost development topology.
- MySQL 8.4, all package migrations, all package tables, foreign keys and UTC session time zone are verified.
- Private recovery storage is writable and native backup/restore works.
- Queue, scheduler, email and monitoring are code-supported but not configured/verified in this environment.

Infrastructure-dependent readiness:
- `exam:verify-deployment` non-production: 2 failures (`native_dump_binary`, `native_client_binary`, Windows extension check).
- `exam:verify-deployment --production`: 8 failures (`explicit_cors_origins`, `native_dump_binary`, `native_client_binary`, `environment_production`, `debug_disabled`, `session_cookie_secure`, `application_origin_https`, `scheduler_recent_heartbeat`).
- `APP_ENV=local`, `APP_DEBUG=true`, HTTP origin, no scheduler heartbeat, no TLS, no offsite backup, no production email/monitoring configuration.

### 21.8 Outstanding defects

| ID | Severity | Status | Summary |
| --- | --- | --- | --- |
| AUD-10 | Low | OPEN | Feedback banners partially unified; auth pages still hand-roll red/amber classes |
| AUD-11 | Low | OPEN | Tab-like controls lack arrow-key navigation |
| AUD-12 | Low | OPEN | Mobile navigation has no focus trap (TASK-05 not started) |
| AUD-13 | Low | OPEN | Display timezone hardcoded in client |
| AUD-14 | Low | OPEN | Forgot-password throttles per email only |
| UAT-BLK-01 | Scope blocker | VERIFIED / CLOSED FOR THIS PHASE | Void path exercised on throwaway attempt 2 (`voided`); verified attempt 1 remains `submitted` |
| UAT-BLK-02 | Scope blocker | VERIFIED / CLOSED FOR THIS PHASE | Backup and isolated restore executed and compared |
| UAT-BLK-03 | Limitation | PARTIALLY CLOSED | Keyboard/focus/Escape verified; no screen-reader or axe evidence |
| AUD-15 | Medium | VERIFIED FIXED | Isolated UAT fixture provisioned and verified |

### 21.9 Environment limitations

- Local development configuration only; no production hostname, TLS certificate or reverse proxy was verified.
- No production-equivalent capacity or soak test was run; 500 concurrent candidates is unverified.
- No screen-reader, axe, zoom/reflow or contrast measurement was performed.
- No offsite encrypted backup retrieval or disaster-recovery drill was performed.
- University stakeholder UAT approval for all 38 functional requirements is not recorded.
- Controlled test artifacts now exist in `wu_examination_uat`: examinations 2 and 3, eligibility records, attempts 2 and 3, and audit rows. Attempt 1, its grade revisions, result version 1 and publication are unchanged.

### 21.10 Evidence references

- `docs/20-comprehensive-end-to-end-audit.md` sections 19-20
- `docs/21-real-browser-uat-results.md`
- `docs/UAT_ENVIRONMENT.md`
- `docs/implementation-status.md`
- `docs/audit-evidence/security-result.json`
- `docs/audit-evidence/test-backend.log`
- `docs/audit-evidence/test-client.log`
- `docs/uat-evidence/01-monitoring.png`
- `docs/uat-evidence/02-result-version-published.png`
- `combined/server/docs/batch12_evidence/production-readiness.json`
- Temporary assurance probes retained under `C:/Users/IT3/AppData/Local/Temp/wu-assurance/`

### 21.11 Recommended final actions

1. Keep the five open low findings (AUD-10-AUD-14) as a small polish/hardening backlog; none blocks production on its own.
2. Run the 500-candidate mixed read/write load in staging with production-equivalent database and application resources.
3. Execute keyboard, screen-reader, zoom and contrast checks with actual assistive technology and record the evidence.
4. Configure production environment values, HTTPS, secure cookies, scheduler heartbeat, queue workers, email delivery and monitoring, then rerun `exam:verify-deployment --production`.
5. Verify offsite encrypted backup retrieval and a full restore into a staging database.
6. Complete university stakeholder UAT sign-off for all 38 functional requirements.
7. Correct the Windows extension check in `DeploymentReadiness::executable()` or set `MYSQL_DUMP_BINARY`/`MYSQL_CLIENT_BINARY` to the `.exe` names in the production environment.

### Final readiness verdicts (Prompt 26)

| Area | Verdict |
| --- | --- |
| Functional implementation | Ready for controlled UAT; automated and real-browser evidence covers the main academic, delivery, grading and publication chain |
| End-to-end UAT | Substantially verified; void, backup/restore and browser accessibility now exercised, but stakeholder sign-off remains |
| Security assurance | Pass for authentication, RBAC, CSRF, IDOR, validation and injection; two low hardening items remain |
| Accessibility assurance | Partially verified; keyboard/focus improvements pass, screen-reader and WCAG tooling not verified |
| Performance assurance | Query-count regressions verified; 50/100 read loads pass locally; 500 and soak unverified |
| Backup and recovery | Pass on isolated native backup and restore with record comparison |
| Infrastructure readiness | Not ready; production environment, TLS, scheduler, queue, monitoring and offsite recovery are unverified |
| Stakeholder acceptance | Not approved; external gate remains open |
| Production readiness | CONDITIONALLY READY FOR PRODUCTION |

**Final overall verdict: CONDITIONALLY READY FOR PRODUCTION.**

---

## 22. Production release gate and university acceptance (Prompt 27, 2026-12-08)

Scope: final evidence-based production release gate. No application source code, schema, migration, seed or UAT record was changed. No deployment was performed. No stakeholder approval was fabricated. Full detail is in `docs/22-production-release-checklist.md`.

### 22.1 Residual findings AUD-10 to AUD-14

All five remain **OPEN** as a low-severity polish/hardening backlog; none is individually production-blocking, and AUD-14 is the only one with a security dimension (nuisance-level, no bypass or leak). Evidence: source inspection plus the Prompt 25/26 regression gates. Minimum actions: AUD-10 adopt shared banner classes on the three auth pages and remaining panels; AUD-11 document or implement arrow-key tablist navigation; AUD-12 trap focus in the mobile drawer; AUD-13 consume `EXAM_DISPLAY_TIMEZONE` on the client via `Intl.DateTimeFormat`; AUD-14 add a per-IP limiter alongside the per-email limiter. None was closed without evidence, and none requires source modification in this phase.

### 22.2 Production release gates

Fifteen gates are defined (G-01 to G-15) covering functional verification, end-to-end UAT, security, accessibility, performance/capacity, backup/DR, production infrastructure, HTTPS/TLS, database readiness, queue/scheduler, email/notification delivery, monitoring/logging, deployment/rollback, data protection and operational support. Each specifies required evidence, current status, responsible owner, acceptance criteria and whether it blocks release. Statuses as of this date: G-09 database readiness is PASS in isolated QA (must be re-verified on the production instance); G-01, G-02, G-03, G-05, G-06, G-13, G-14 are PARTIAL; G-04, G-07, G-08, G-10, G-11, G-12, G-15 are PENDING. All except G-09 block release.

### 22.3 University stakeholder acceptance

Acceptance criteria are recorded for all eight proposal actors (System Administrator, Registrar represented by Examination Officer, Dean, Department Head, Examination Officer, Instructor, Grader/Verifier as permission-based rather than a role, Student). Major verified workflows and expected outcomes are listed per role. Two roles in the brief are not seeded roles and are mapped honestly: Registrar → `examination_officer`; Grader/Verifier → instructor permissions plus officer/dean/department-head verification, enforced per record. All eight must formally approve their scoped workflows before production; no signature or approval has been recorded. `FR_ACCEPTANCE.csv` and `NFR_ACCEPTANCE.csv` remain `NOT EXECUTED` / `PENDING APPROVAL` with no reviewer, date or signature.

### 22.4 Production deployment readiness

Required production environment variables, secret-management requirements, database configuration, Sanctum/session settings, HTTPS configuration, queue/scheduler configuration, storage permissions, logging/monitoring, backup schedule, recovery procedures, migration/rollback strategy and initial administrator provisioning are recorded in `docs/22-production-release-checklist.md` §4. `APP_KEY` must be preserved; no secret value is exposed anywhere; the first administrator is provisioned via the hidden-prompt `exam:create-admin` with no default password. No production infrastructure was modified.

### 22.5 Capacity and disaster-recovery gates

The 500-candidate load test remains unexecuted and is not claimed as passed. A realistic staging plan is recorded: 500 synthetic candidates, 30-question paper, 60-minute window, ramp to 250 concurrent over 10 minutes, sustain 30 minutes, 10 s autosave, a 100-candidate submission burst at T+50 minutes, 20 staff clients, with failure thresholds (error rate < 1%, autosave P95 < 3 s, submission P95 < 5 s, zero deadlocks, no lost acknowledged saves) and recovery expectations. Offsite encrypted backup retrieval and a full DR drill remain unexecuted; a staging DR plan is recorded with record comparison against attempt 1, its six grade revisions and published result version v1.

### 22.6 Final decision

| Area | Verdict |
| --- | --- |
| Technical readiness | CONDITIONALLY APPROVED |
| Security readiness | CONDITIONALLY APPROVED |
| Functional acceptance | CONDITIONALLY APPROVED |
| Accessibility acceptance | PENDING |
| Infrastructure readiness | PENDING |
| University stakeholder acceptance | PENDING |
| Overall production authorization | BLOCKED (not approved) |

**The system is not declared production-ready.** It remains CONDITIONALLY READY FOR PRODUCTION. Mandatory release gates G-01 to G-08, G-10 to G-15 remain open, the 500-candidate load test and offsite DR drill are unexecuted, and no stakeholder approval has been recorded. The backend and data model are sound; the remaining work is institutional (hosting, TLS, capacity, accessibility tooling, offsite recovery, stakeholder sign-off) plus the small low-severity hardening backlog AUD-10 to AUD-14.

### 22.7 Evidence references

- `docs/22-production-release-checklist.md`
- `docs/21-real-browser-uat-results.md`
- `docs/UAT_ENVIRONMENT.md`
- `docs/BATCH12_DEPLOYMENT.md`
- `docs/BATCH12_OPERATIONS.md`
- `docs/BATCH12_ACCEPTANCE.md`
- `GO_LIVE_STATUS.json`
- `FR_ACCEPTANCE.csv`, `NFR_ACCEPTANCE.csv`
- `docs/audit-evidence/security-result.json`
- `docs/audit-evidence/test-backend.log`
- `docs/audit-evidence/test-client.log`
