# DEFENSE_CODE_MAP — exact reading list for the defense-critical four areas

Paths are relative to the repo root (`combined/`). Line numbers were captured from the working tree at the
2027-01-15 post-Phase-01B-cleanup state (question pools removed; fixed-paper delivery only). Read the listed
ranges end-to-end before defending each area; every claim in the oral defense should be traceable to one of
these locations.

## (a) RBAC and organizational scoping (8 actors)

| File | Lines | What to read |
|---|---|---|
| `server/app/Services/AccessControl.php` | 20-56 (`assignments`), 58-63 (`require`), 65-81 (`unitIds`), 83-89 (`requireUnit`), 91-156 (`scope`), 157-end (`personalClause`) | Grant resolution = role permissions ∪ direct grants, request cache, inactive-user collapse, ancestor-closed unit expansion, per-resource WHERE scoping (global / unit / assigned / self), `1 = 0` fail-closed default. |
| `server/app/Services/DirectPermissions.php` | 12-24 (`grants`), 26-end (`save/remove` via `ControlPlane`) | Direct per-user grants and their scope modes; administrative codes cannot be re-granted directly. |
| `server/app/Services/ExaminationAccess.php` | 17-53 (`query`), 54-68 (`exam`), 69-77 (`offering`), 78-end (`question`, incl. `edit: true` author/unit/global rule) | Examination/question/category scoping used by every exam-side controller. |
| `server/app/Services/GradingAccess.php` | 16-36 (`attempt`), 37-53 (`run`), 54-end (`versionAttempt`) | Attempt resolution re-runs the scoped examination query (IDOR block) and re-reads the actor under lock (inactive/stale `auth_version` rejection). |
| `server/app/Services/StudentExaminationAccess.php` | 17-23 (`require`), 36-45 (`owned`), 46-end (`context`) | Student delivery permission checks and attempt-ownership resolution. |
| `server/app/Providers/AppServiceProvider.php` | 22 (`Sanctum::getAccessTokenFromRequestUsing(fn () => '')` — no bearer tokens), 26-44 (rate limiters), 40-48 (`Gate::policy` registry loop + `UserPolicy`) | Policy registration and auth plumbing. |
| `server/routes/api.php` | 38-41 (pre-auth routes behind `browser.session:login` + `throttle:login`), 42 (the `browser.session`, `auth:sanctum`, `active.session`, `throttle:api` group wrapping every API route) | Route-level middleware chain; authorization itself lives in services/policies. |
| `server/app/Policies/*.php` (16 files, incl. `AcademicPolicy.php`, `CourseOfferingPolicy.php`, `UserPolicy.php`) | whole files | Per-resource policy `view/viewAny/create/update/delete` consuming the same assignment objects. |
| `server/app/Http/Controllers/Api/V1/AuthController.php` | 23-52 (`login`), 53-57 (`me`), 58-end (`logout`) | Timing-equalized login, transactional active/`auth_version` re-check, session regeneration, audited logout. |
| `client/src/lib/access.ts` | 2-9 (`can`), 10-35 (`safeRedirect`), 36-52 (`routeAllowed`), 53-56 (`securityRedirect`), 57-end (`landingName`) | Client-side permission/redirect logic (display-only; server is authoritative). |
| `client/src/router.ts` | 8 (`permissions?: string[]` meta contract), 83-262 (per-route `meta.permissions`, incl. `scope: 'self'` student routes), 327-340 (`router.beforeEach` guard chain) | Permission-driven route guards and navigation filtering. |
| Tests to cite | `server/tests/Feature/AccountsAndAccessTest.php`, `ScopeAndAuditTest.php`, `BatchTwelveReleaseTest.php` | Cross-actor IDOR/scope-escalation regressions. |

## (b) Immutable paper and question versioning

| File | Lines | What to read |
|---|---|---|
| `server/app/Services/QuestionBank.php` | 57-159 (`revise` — append-only next `question_versions` row, `expected_version_no` optimistic 409), 160-169 (`archive`), 170-205 (`assertComplete`), 206-end (`version`, incl. `keys: true` gating) | Question content never mutates in place; keys are a separate capability. |
| `server/app/Services/ExaminationAuthoring.php` | 107-119 (`current`, draft-only mutation refusal), 120-134 (`noAttempts` — `lockForUpdate` over attempts, 409 guard), 135-158 (`update`), 159-194 (`paper` — delete/reinsert under draft + no-attempt locks), 195-end (`transition`) | Revision immutability and paper protection once any attempt exists. |
| `server/app/Services/ExaminationAttempts.php` | 17-80 (`start` — attempt binds `examination_revision_id`, snapshots `attempt_questions`) | Students are pinned to the exact revision/question versions they started with. |
| `server/database/migrations/2026_10_27_000025_create_question_versions_table.php` | 23-32 (`version_no` unique `(question_id, version_no)` + CHECK > 0) | DB-level append-only version numbering. |
| `server/database/migrations/2026_10_27_000038_create_examination_revisions_table.php` | 23-43 (`revision_no` unique, `status` enum, CHECK > 0) | Revision numbering/state constraints. |
| `server/database/migrations/2026_10_27_000039_create_examination_questions_table.php` | 22-29 (FKs restrict; unique `(revision, question_version_id)` and `(revision, position)`) | Paper rows pin exact question versions. |
| `server/database/migrations/2026_10_27_000043_create_attempt_questions_table.php` | 25-26 (unique attempt/question and attempt/position) | Attempt snapshot uniqueness. |
| Tests to cite | `server/tests/Feature/BatchThreeAuthoringTest.php`, `BatchNineWorkspaceTest.php` | Version/revision immutability and stale-version 409/422 regressions. |

## (c) Timer, synchronous deadline expiry, autosave conflict handling

| File | Lines | What to read |
|---|---|---|
| `server/app/Services/ExaminationAttempts.php` | 17-80 (`start`: window validated before allocation, clock re-read after lock waits, `deadline = min(now+duration, ends_at)`), 81-101 (`read`: `expire()` then status re-check), 102-177 (`save`: fresh UTC timestamp, `expire()` before persisting, revision/byte-identical-replay conflict rules, batch ≤ 50), 178-220 (`submit`: double `expire()`, late submits answered `deadline_elapsed` without state change), 221-229 (`window`), 230-253 (`expire` — synchronous auto-submit + immediate grading), 254-end (`expireOne` for the scheduled backfill command) | Server-authoritative timing; the cron command is redundancy only. |
| `server/app/Console/Commands/ExpireExaminationAttempts.php` | 17-end (`handle`) | Backfill command (not the enforcement path). |
| `server/database/migrations/2026_10_27_000044_create_responses_table.php` | 23-28 (`save_revision` default 1, unique per attempt question, CHECK > 0) | Optimistic autosave revision storage. |
| `client/src/lib/attemptSession.ts` | 14-46 (session API/issue contracts), 47-end (`AttemptSession` — countdown, periodic save loop, conflict/error surfacing) | Client timer and autosave loop driven by server `server_now`/`remaining_seconds`. |
| Tests to cite | `server/tests/Feature/BatchFourDeliveryTest.php`, `client/src/lib/attemptSession.test.ts` (19 tests) | Deadline/autosave behavior including disconnected expiry. |

## (d) Grading → review → publish → revoke

| File | Lines | What to read |
|---|---|---|
| `server/app/Services/AutomaticGrading.php` | 21-end (`forAttempt`) | Objective grading on submit and on synchronous expiry; grading retry endpoint separate. |
| `server/app/Services/GradeBook.php` | 18-37 (`question`), 38-96 (`questions` — batch identity/type/max-mark/matching-method load), 97-135 (`manual` — objective types refused, `expected_grade_revision` 409, append-only corrections), 136-end (`snapshot` — attempt must cover the exact paper) | Manual grading and correction invariants. |
| `server/app/Services/ResultWorkflow.php` | 21-68 (`calculate` — pinned input grade revisions via `result_version_grades`), 69-73 (`independent` — self-approval prevention for both calculator and grade authors), 74-end (`transition`: review/publish/revoke; publish requires `approved`, atomically revokes/supersedes the prior live publication; revoke is a distinct reasoned transition) | Result state machine. |
| `server/app/Services/ResultMath.php` | 13-25 (`forVersion`), 26-72 (`forVersions`), 73-120 (`compute` — exact decimals, pinned scale bands), 121-end (`staff`) | Score computation from immutable inputs. |
| `server/app/Http/Controllers/Api/V1/GradingController.php` | 23-66 (`show` — script DTO with capability-gated key material), 67-74 (`automatic`), 75-79 (`manual`), 80-84 (`correction`), 85-end (`history`) | Grading HTTP surface and per-question capabilities. |
| `server/app/Http/Controllers/Api/V1/ResultController.php` | 21-48 (`versions/show/reviews`), 49-73 (`calculate/submit/review/publish/revoke` delegating to `ResultWorkflow::transition`), 74-end (`act`) | Result workflow endpoints; every action resolves the attempt through `GradingAccess::versionAttempt` (scoped). |
| `server/app/Http/Controllers/Api/V1/StudentResultController.php` | 20-27 (`query` — own enrollment, eligible, submitted/auto_submitted, published, non-revoked), 28-end (`present` — 409 on ambiguous publication) | Student-facing published-result boundary. |
| `server/database/migrations/2026_10_27_000049_create_grade_revisions_table.php` | 23-33 (`revision_no` unique `(response_id, revision_no)` + CHECK) | Append-only grade history. |
| `server/database/migrations/2026_10_27_000051_create_result_versions_table.php` | 23-31 (`version_no` unique, status enum) | Result version numbering/state. |
| `server/database/migrations/2026_10_27_000054_create_result_publications_table.php` | 24-33 (`published_at`, nullable `revoked_at`, unique per result version, CHECK revoked ≥ published) | One live publication per version. |
| Tests to cite | `server/tests/Feature/BatchFiveGradingTest.php`, `BatchElevenResultsWorkspaceTest.php`, `StudentResultsQueryCountTest.php`, `GradingScriptQueryCountTest.php` | Grading/review/publication/revocation and self-approval-prevention regressions. |

## Companion reading (defense-supporting)

- `server/docs/FR_TRACEABILITY.md` — final FR-01..38 register with corrected test filenames.
- `AUDIT_REPORT_VERIFIED.md` (repo root, two directories above `server/docs/`) — hostile audit narrative and the post-cleanup execution record appended as its final section.
- `server/app/Services/AuditService.php` lines 14-32 (`record`, `sanitize`) — audit writes without sensitive payloads.
- `server/app/Services/DatabaseRecovery.php` lines 15-29 (`authorize`), 30-48 (`lock`), 74-103 (`dump`), 131-end (`backup`/restore/verify orchestration) — backup/restore security (credentials never on command lines).
