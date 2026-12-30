# Original FR traceability after Batch 5

Original statements are retained verbatim. No table or generic route is used as evidence of an unimplemented examination workflow.

## FR-01

FR-01: User Authentication:  The system shall allow authorized users to log in and log out securely using their credentials.

Status: Implemented in Batch 2 for the identity/academic scope described in the API guide; tested behavior and execution limits are recorded separately.

## FR-02

FR-02: User Management: The system shall allow the administrator to create, update, deactivate, and manage user accounts.

Status: Implemented in Batch 2 for the identity/academic scope described in the API guide; tested behavior and execution limits are recorded separately.

## FR-03

FR-03: Role-Based Access Control: The system shall assign roles and permissions to administrators, examination officers, department heads, instructors, and students.

Status: Implemented in Batch 2 for the identity/academic scope described in the API guide; tested behavior and execution limits are recorded separately.

## FR-04

FR-04: Student Management — The system shall allow authorized users to register, update, view, and manage student information.

Status: Implemented in Batch 2 for the identity/academic scope described in the API guide; tested behavior and execution limits are recorded separately.

## FR-05

FR-05: Instructor Management — The system shall allow authorized users to manage instructor profiles and examination responsibilities.

Status: Instructor profiles, teaching assignments, scoped question/exam authoring, closed-script marking and grading responsibilities implemented in Batches 2–5.

## FR-06

FR-06: Department and Program Management — The system shall allow the system administrator to manage colleges, departments, academic programs, courses, and sections.

Status: Implemented in Batch 2 for the identity/academic scope described in the API guide; tested behavior and execution limits are recorded separately.

## FR-07

FR-07: Course Management — The system shall allow authorized users to create, update, assign, and manage course information.

Status: Implemented in Batch 2 for the identity/academic scope described in the API guide; tested behavior and execution limits are recorded separately.

## FR-08

FR-08: Examination Scheduling — The system shall allow examination officers and authorized instructors to schedule examinations by course, date, time, duration, and target student group.

Status: Implemented: offering-scoped draft scheduling and checked release windows; student schedule views remain Batch 4.

## FR-09

FR-09: Examination Creation — The system shall allow authorized instructors to create examinations by defining titles, instructions, examination types, start and end times, and duration.

Status: Implemented: examination identities and versioned draft settings.

## FR-10

FR-10: Question Bank Management — The system shall allow instructors to create, edit, categorize, store, and reuse examination questions.

Status: Implemented: course categories, immutable content versions, scoped reuse and archival.

## FR-11

FR-11: Question Type Management — The system shall support multiple-choice, true/false, matching, short-answer, and essay questions.

Status: Implemented for authoring/storage of all five proposal types; delivery and grading remain later batches.

## FR-12

FR-12: Examination Paper Preparation — The system shall allow instructors to select questions from the question bank and prepare examination papers according to course requirements.

Status: Implemented: exact question-version paper composition and computed total marks.

## FR-13

FR-13: Examination Configuration — The system shall allow authorized users to configure examination duration, question order, marks, attempt limits, and availability settings.

Status: Configuration plus persisted fixed/random question delivery and configured attempt-limit enforcement implemented. No option-order randomization is added.

## FR-14

FR-14: Student Examination Eligibility — The system shall allow authorized users to manage and verify students' eligibility to participate in examinations.

Status: Explicit decisions plus current eligibility/enrollment/admission/membership checks at start and live operations implemented.

## FR-15

FR-15: Examination Publication — The system shall allow authorized users to publish, schedule, unpublish, or cancel examinations.

Status: Release state commands retained; active attempt guards now use shared identity/current-read locking. In-progress void is a separate audited command, not exam cancellation.

## FR-16

FR-16: Student Examination Access — The system shall allow eligible students to view and access examinations assigned to them during the permitted examination period.

Status: Backend own schedule/access and current window/eligibility enforcement implemented. Student UI remains frontend work.

## FR-17

FR-17: Online Examination Delivery — The system shall present examination questions to students through a web-based interface.

Status: Safe student-only paper/answer DTO and stable order implemented. A rendered web examination screen is not bundled.

## FR-18

FR-18: Examination Timer — The system shall display the remaining examination time and automatically end the examination when the permitted duration expires.

Status: Server deadline allocation/checks and automatic closure implemented, including disconnected expiry. Client countdown display remains frontend integration.

## FR-19

FR-19: Answer Submission — The system shall allow students to save and submit their answers electronically.

Status: Typed normalized save and idempotent submission APIs implemented; submission freezes last acknowledged server state.

## FR-20

FR-20: Automatic Answer Saving — The system shall periodically save students' responses during an examination to reduce the risk of losing work.

Status: Backend autosave endpoint, optimistic response revisions, atomic batches and replay handling implemented. Actual periodic browser save loop remains frontend work.

## FR-21

FR-21: Examination Attempt Management — The system shall record and manage students' examination attempts according to the configured rules.

Status: Allocation/resume, limits, frozen order, receipts, expiry, scope checks and in-progress void implemented. Retroactive graded/result voiding remains later review work.

## FR-22

FR-22: Automatic Objective Grading — The system shall automatically grade supported objective questions, such as multiple-choice and true/false questions, based on predefined answer keys.

Status: Implemented: MCQ exact-set, true/false and configured automatic matching rules on submission/expiry plus safe legacy retries; no AI grading.

## FR-23

FR-23: Manual Answer Grading — The system shall allow authorized instructors to evaluate short-answer and essay questions manually.

Status: Implemented: closed-script reads, manual short-answer/essay/manual matching marks and reasoned append-only corrections with scope and revision checks.

## FR-24

FR-24: Result Calculation — The system shall calculate examination scores based on assigned marks, grading rules, and applicable weightings.

Status: Implemented: exact decimal per-attempt totals/percentage/weighting and pinned-scale bands from exact immutable grade revisions. No invented retake/course aggregation policy.

## FR-25

FR-25: Result Review and Approval — The system shall allow authorized instructors and examination officers to review and approve examination results before publication.

Status: Implemented: calculated versions, submission, independent review/approval/rejection, stale-input prevention and retained review history.

## FR-26

FR-26: Result Publication — The system shall allow authorized users to publish approved results for eligible students to view.

Status: Implemented: explicit approved publication, atomic replacement and reasoned revocation; publication records/history retained.

## FR-27

FR-27: Student Result Access — The system shall allow students to view their published examination results securely.

Status: Implemented backend self-only active publication list/detail, without answer scripts, feedback or keys. Student results UI remains frontend work.

## FR-28

FR-28: Examination Reports — The system shall generate reports on examination schedules, student participation, submitted answers, scores, and results.

Status: Pending later examination/operations batch; normalized storage remains available.

## FR-29

FR-29: Student Participation Tracking — The system shall record student participation, examination attempts, submissions, and completion status.

Status: Attempts, saves, submissions, expiry and scoped participation metadata implemented. Consolidated reporting remains later work.

## FR-30

FR-30: Notifications and Announcements — The system shall notify relevant users about examination schedules, updates, availability, deadlines, and result publication.

Status: Pending later examination/operations batch; normalized storage remains available.

## FR-31

FR-31: Examination Record Management — The system shall store and retrieve examination papers, student responses, scores, and results.

Status: Question/paper/attempt/response/grade/result/publication histories retained with scoped backend reads. Consolidated reporting remains later work.

## FR-32

FR-32: Audit Trail Management — The system shall record important user activities, including examination creation, schedule changes, grading, and result publication.

Status: Transactional audit now includes automatic/manual grade revisions, empty response baselines, result calculation/review/publication/revocation. No answer/feedback payloads copied into audit.

## FR-33

FR-33: Examination Security Management — The system shall restrict access to examination questions, answer keys, student responses, and results according to user permissions.

Status: Identity, question/key, own response, closed-script, result and publication boundaries implemented and tested. Deployment security review remains unverified.

## FR-34

FR-34: Backup and Recovery Management — The system shall support backup and restoration of examination-related data.

Status: Pending later examination/operations batch; normalized storage remains available.

## FR-35

FR-35: Dashboard Management — The system shall provide role-specific dashboards displaying relevant information, activities, schedules, and examination statistics.

Status: Pending later examination/operations batch; normalized storage remains available.

## FR-36

FR-36: Data Export — The system shall allow authorized users to export examination reports and results in appropriate formats, such as PDF and Excel.

Status: Pending later examination/operations batch; normalized storage remains available.

## FR-37

FR-37: Examination History — The system shall maintain historical examination records for authorized review, reporting, and academic reference.

Status: Pending later examination/operations batch; normalized storage remains available.

## FR-38

FR-38: System Configuration — The system shall allow authorized administrators to configure academic years, semesters, examination rules, grading scales, and system-wide settings.

Status: Academic periods, examination types, typed examination rules and immutable grading-scale configuration implemented. Deployment security/configuration remains explicit environment setup; backup/recovery remains later work.

## Actors

ACT-01: System Administrator: Manages user accounts, roles, permissions, system configurations, and overall system maintenance.

ACT-02: Examination Officer :  Manages examination schedules, coordinates examination activities, monitors participation, and oversees examination records and result processing.

ACT-03: Department Head:  Oversees examinations within the department, reviews examination schedules, monitors academic activities, and coordinates with instructors and examination officers.

ACT-04: Instructor/Lecturer:  Creates examinations, prepares questions, manages question banks, evaluates subjective answers, calculates marks, and submits results for approval.

ACT-05: Student:  Views examination schedules, accesses assigned examinations, answers questions, submits responses, and views published results.

ACT-06: College/Academic Dean : Monitors examination activities across departments, reviews academic reports, and supports academic quality assurance.

ACT-07: ICT Support Officer:  Provides technical support, monitors system availability, assists users, and helps maintain system security and performance.

ACT-08: Auditor/Quality Assurance Officer :  Reviews examination records, audit logs, and reports to support accountability, compliance, and academic quality assurance.

Examination review remains in the original functional scope and is not dropped; its HTTP workflow is implemented in Batch 3. No proctoring, billing, AI grading, public registration, additional actor or invented administrative module is introduced.

## Batch 6 current continuation
The original 38 requirement statements and actor/question-type scope are retained above. Historical earlier-batch status cells describe their delivery date. Current operations coverage adds actual schedule/history/answer/participation/published-result reports and bounded exports; permission-scoped dashboards; targeted in-app announcements, event notices and reminders; real private native backups and isolated empty-target restores. Administrative role/direct-capability access is dynamic. No email/SMS or production restore cutover is claimed. The operations SPA is runnable; full academic/examination/grading/result UI coverage remains incomplete. Consult BATCH6_API, ACCESS, OPERATIONS, FRONTEND and VERIFICATION for exact evidence and limits.

## Batch 7 current continuation
Original requirement statements are unchanged. Batch 7 strengthens the existing backup/recovery and verification behavior with signed snapshot evidence, restored schema/row/FK/CHECK checks, failure/tamper testing and a read-only verification UI. Existing legacy backups remain restorable without inventing verified status. No new actor, academic rule, question type, email/SMS feature or unimplemented workflow screen is claimed. Read BATCH7_VERIFICATION.md for observed results.


## Batch 8 frontend continuation

Original 38 statements above are unchanged. Batch 8 adds Vue coverage for FR-02–07 and FR-38 academic/profile/enrollment/period operations, role assignment UI supporting FR-03, and FR-10–11 question category and five-type versioned authoring. The existing backend implementations, scopes and constraints remain authoritative. FR-09/12–14 examination setup/paper/eligibility Vue work, student timed delivery/monitoring and grading/result Vue work remain later batches. New screen coverage does not constitute final NFR or university acceptance; see BATCH8_WORKFLOWS.md and BATCH8_VERIFICATION.md.


## Batch 9 examination frontend continuation

The original 38 statements above are unchanged. Batch 9 adds Vue preparation/scheduling coverage for FR-08–09, exact-version paper preparation for FR-12, configuration for FR-13/38, scoped eligibility for FR-14 and reviewed release for FR-15. Existing five-type bank content is reused without answer-key disclosure. All prior backend contracts remain, with consistent paper visibility in HTTP mutation responses. Student timed delivery/monitoring and grading/result Vue journeys remain Batches 10–11; whole-system NFR/UAT acceptance remains Batch 12. See BATCH9_WORKFLOWS.md and BATCH9_VERIFICATION.md.


## Batch 10 delivery and participation frontend continuation

The original 38 FR statements above are unchanged. Batch 10 adds student schedule/access screens for FR-16, safe five-type rendered delivery for FR-17, a server-anchored countdown/authoritative expiry flow for FR-18, acknowledged saves/final submission for FR-19, serialized periodic saving and explicit recovery/conflict choices for FR-20, explicit allocation/resume/history for FR-21 and scoped participation receipts for FR-29/37. Earlier backend FR-22–27 grading/result contracts remain; their Vue screens remain Batch 11. FR coverage here does not certify final NFR, load, accessibility or university UAT; see BATCH10_WORKFLOWS.md and BATCH10_VERIFICATION.md.


## Batch 11 grading and publication frontend continuation

The original 38 FR statements above are unchanged. Batch 11 adds authorized script viewing, automatic-grading retry and human/manual grading/corrections/history screens for FR-22–23; exact pinned result calculation/version history for FR-24; independent decisions and retained review history for FR-25; explicit publication, atomic replacement and reasoned revocation for FR-26; and self-only active published-result list/detail for FR-27. Scoped historical version/marking views also support FR-37. Original backend rules, actors, capabilities and normalized storage remain. Batch 12 still requires whole-system FR/NFR acceptance, operational deployment and user verification; this continuation does not invent UAT signatures or production performance. See BATCH11_WORKFLOWS.md and BATCH11_VERIFICATION.md.


## Batch 12 final engineering acceptance checkpoint

The original 38 FR statements are retained. Current whole-system test/acceptance mapping is FR_ACCEPTANCE.csv; original proposal wording is preserved there verbatim. Batch 12 closes the audit-reading UI gap, keeps report discovery SQL-paginated and strengthens operational proxy/session/schema/scheduler readiness. All academic, preparation/delivery, grading/publication, student-result, reporting/notification/export and recovery work remains. Historical status paragraphs above record earlier checkpoints; use BATCH12_VERIFICATION.md and the final acceptance registers for current evidence. The engineering package does not invent university UAT, capacity thresholds, RPO/RTO or actual host approval. GO_LIVE_STATUS.json lists external blockers.

## Final verified FR register — post Phase-01B cleanup (2027-01-15)

The unbilled Phase-01B question-pool / per-attempt MCQ-option-randomization experiment was **removed in full** (OPTION A): pool controller, policy, service, models (`QuestionPool`, `ExaminationRevisionPool`, `AttemptQuestionOption`), the seven `2027_01_15_*` migrations, pool tests/fixtures, pool routes, pool schema-manifest entries, and the frontend pool page/store/API/type modules. No FR between FR-01 and FR-38 required pools; FR-10/13/17 are satisfied by the fixed-paper path (FR-13 keeps fixed/random question order with **no option-order randomization**, exactly as stated above).

Register extracted from the removed root report `SYSTEM_IMPLEMENTATION_AND_REQUIREMENTS_AUDIT.md`, corrected: the four nonexistent test filenames it cited are replaced by the real files (`AuthenticationAdditionalTest.php` → `AuthenticationAdminE2ETest.php`; `PoolBasedGradingTest.php` → `BatchFiveGradingTest.php`; `NormalizationConsistencyTest.php` → `tests/Unit/NormalizationContractTest.php`; `AttemptPresenterTest.php` → `AttemptPresenterQueryCountTest.php`), and every pool-only reference is dropped.

| FR | Requirement summary | Backend implementation | Frontend | Test files (verified on disk) | Status |
|---|---|---|---|---|---|
| 01 | Authentication (login/logout/reset) | `AuthController` login/me/logout/forgot/reset | `LoginPage.vue`, `ForgotPasswordPage.vue`, `ResetPasswordPage.vue` | `AuthenticationTest.php`, `AuthenticationAdminE2ETest.php`, `PasswordResetTest.php` | VERIFIED IN CODE |
| 02 | User management | `UserController` | `AccountsPage.vue` | `AccountsAndAccessTest.php` | VERIFIED IN CODE |
| 03 | RBAC for 8 actors | `AccessController`, `DirectPermissions`, `AccessControl`, policies | `AccessPage.vue`, `UserRoleAssignments.vue` | `AccountsAndAccessTest.php`, `ScopeAndAuditTest.php`, `BatchTwelveReleaseTest.php` | VERIFIED IN CODE |
| 04 | Student management | `StudentProfileController` | `AcademicResourcePage.vue` | `AcademicManagementTest.php` | VERIFIED IN CODE |
| 05 | Instructor management | `InstructorProfileController`, `InstructorAssignmentController` | `AcademicResourcePage.vue` | `AcademicManagementTest.php` | VERIFIED IN CODE |
| 06 | Department/program hierarchy | `AcademicUnitController`, `ProgramController`, `SectionController` | `AcademicHubPage.vue`, `AcademicResourcePage.vue` | `AcademicManagementTest.php` | VERIFIED IN CODE |
| 07 | Course management | `CourseController`, `CourseOfferingController`, `ProgramCourseController`, `CourseEnrollmentController` | `AcademicResourcePage.vue` | `AcademicManagementTest.php` | VERIFIED IN CODE |
| 08 | Examination scheduling | `ExaminationController::schedule`, window validation in `ExaminationAuthoring` | `ExaminationDetailPage.vue` | `BatchNineWorkspaceTest.php` | VERIFIED IN CODE |
| 09 | Examination creation | `ExaminationController::store` → `ExaminationAuthoring::create` | `ExaminationCreatePage.vue`, `ExaminationDetailPage.vue` | `BatchThreeAuthoringTest.php` | VERIFIED IN CODE |
| 10 | Question bank | `QuestionBankController`, `QuestionBank` (categories, immutable versions) | `QuestionBankPage.vue`, `QuestionEditor.vue` | `BatchThreeAuthoringTest.php`, `BatchEightWorkspaceTest.php` | VERIFIED IN CODE (fixed-paper path only) |
| 11 | Five question types | `QuestionBank::revise/assertComplete/version` type graphs | `QuestionEditor.vue`, `StudentAnswer.vue`, `ScriptAnswer.vue` | `BatchThreeAuthoringTest.php` | VERIFIED IN CODE |
| 12 | Paper preparation | `ExaminationController::paper/paperRead` → `ExaminationAuthoring::paper` | `ExaminationPaper.vue` | `BatchNineWorkspaceTest.php` | VERIFIED IN CODE |
| 13 | Exam configuration | `ExaminationConfigurationController`, validation parity | `ExamSettingsForm.vue`, `ExaminationConfigurationPage.vue` | `BatchFourDeliveryTest.php`, `ExaminationConfigurationPage.test.ts` | VERIFIED IN CODE (no option-order randomization) |
| 14 | Eligibility | `ExaminationController::eligibility/eligibilityStore` | `ExaminationEligibility.vue` | `BatchFourDeliveryTest.php` | VERIFIED IN CODE |
| 15 | Publication lifecycle | `ExaminationAuthoring::transition` submit/review/schedule/publish/unpublish/cancel | `ExaminationDetailPage.vue`, `WorkflowHistory.vue` | `BatchNineWorkspaceTest.php` | VERIFIED IN CODE |
| 16 | Student exam access | `StudentExaminationController::schedules` | `StudentExaminationsPage.vue` | `BatchTenDeliveryWorkspaceTest.php` | VERIFIED IN CODE |
| 17 | Online delivery | `ExaminationAttempts::start/read`, `AttemptPresenter::live` | `StudentAttemptPage.vue`, `StudentAnswer.vue` | `BatchFourDeliveryTest.php` | VERIFIED IN CODE (fixed-paper path) |
| 18 | Timer + auto expiry | synchronous `window()`/`expire()`, `ExpireExaminationAttempts` command | `AttemptSession` (`src/lib/attemptSession.ts`) | `BatchFourDeliveryTest.php`, `src/lib/attemptSession.test.ts` | VERIFIED IN CODE (cron-independent enforcement) |
| 19 | Answer submission | `StudentExaminationController::save/submit` | `StudentAttemptPage.vue` | `BatchFourDeliveryTest.php` | VERIFIED IN CODE |
| 20 | Autosave | optimistic `save_revision` batch saves + replay tolerance | `AttemptSession` periodic loop | `BatchFourDeliveryTest.php`, `src/lib/attemptSession.test.ts` | VERIFIED IN CODE |
| 21 | Attempt management | `ExaminationAttempts` allocation/resume/limit/void, `AttemptMonitorController` | `StudentAttemptsPage.vue`, `AttemptMonitoringPage.vue`, `AttemptMonitorDetailPage.vue`, `StaffAttemptPage.vue` | `BatchTenDeliveryWorkspaceTest.php`, `AttemptPresenterQueryCountTest.php` | VERIFIED IN CODE |
| 22 | Automatic grading | `AutomaticGrading`, `GradingController::automatic`, `GradeObjectiveAttempts` | `GradingScriptPage.vue` | `BatchFiveGradingTest.php`, `GradingScriptQueryCountTest.php` | VERIFIED IN CODE |
| 23 | Manual grading/corrections | `GradeBook::manual`, `GradingController::manual/correction/history` | `GradeEditor.vue`, `GradingScriptPage.vue`, `ScriptAnswer.vue` | `BatchElevenResultsWorkspaceTest.php`, `src/components/GradeEditor.test.ts` | VERIFIED IN CODE |
| 24 | Result calculation | `ResultWorkflow::calculate`, `ResultMath` exact decimals | `AttemptResultsPage.vue`, `ResultVersionPage.vue`, `ResultTotals.vue` | `BatchFiveGradingTest.php`, `StudentResultsQueryCountTest.php` | VERIFIED IN CODE |
| 25 | Review/approval | `ResultWorkflow::transition(review)` + `independent()` | `ResultVersionPage.vue`, `WorkflowHistory.vue` | `BatchFiveGradingTest.php` | VERIFIED IN CODE |
| 26 | Publication/revocation | `ResultWorkflow::transition(publish/revoke)` atomic replace | `ResultVersionPage.vue` | `BatchElevenResultsWorkspaceTest.php` | VERIFIED IN CODE |
| 27 | Student result access | `StudentResultController` own-published-only | `StudentResultsPage.vue`, `StudentResultPage.vue` | `BatchElevenResultsWorkspaceTest.php`, `src/pages/StudentResultPage.test.ts` | VERIFIED IN CODE |
| 28 | Reports | `OperationsController::report/reportOptions`, `ExaminationReports` | `ReportsPage.vue` | `BatchSixOperationsTest.php`, `src/pages/ReportsPage.test.ts` | VERIFIED IN CODE |
| 29 | Participation tracking | attempt status tracking + monitoring endpoints | monitoring pages | `BatchTenDeliveryWorkspaceTest.php` | VERIFIED IN CODE |
| 30 | Notifications/announcements | `CommunicationController`, `NotificationDispatch`, `DispatchExaminationReminders` | `NotificationsPage.vue`, `AnnouncementsPage.vue` | `BatchSixOperationsTest.php` | VERIFIED IN CODE |
| 31 | Record retention | full versioned schema, **72 tables** | history components | `SchemaIntegrityTest.php`, `tests/Unit/NormalizationContractTest.php` | VERIFIED IN CODE |
| 32 | Audit trail | `AuditService`, `AuditController` | `AuditPage.vue` | `ScopeAndAuditTest.php`, `BatchTwelveReleaseTest.php`, `src/pages/AuditPage.test.ts` | VERIFIED IN CODE |
| 33 | Security | closed-script gating, key isolation, own-result enforcement | server-enforced | `ScopeAndAuditTest.php`, `BatchFiveGradingTest.php` | VERIFIED IN CODE |
| 34 | Backup/recovery | `DatabaseRecovery`, backup/restore/verify commands + endpoints | `BackupsPage.vue`, `RecoveryVerification.vue` | `BatchSevenRecoveryTest.php`, `src/components/RecoveryVerification.test.ts` | PARTIAL — legacy manifest-less backups cannot auto-verify (explicit refusal path) |
| 35 | Dashboards | `OperationsController::dashboard` scoped widgets | `DashboardPage.vue` | `BatchSixOperationsTest.php` | VERIFIED IN CODE |
| 36 | Exports | `OperationsController::export`, `ReportExport` CSV/XLSX/PDF | `ReportsPage.vue` | `BatchSixOperationsTest.php` | VERIFIED IN CODE |
| 37 | History | versioned revisions/grades/results + history report | `WorkflowHistory.vue`, `ResultVersionPage.vue` | `BatchElevenResultsWorkspaceTest.php` | VERIFIED IN CODE |
| 38 | System configuration | `AcademicYearController`, `SemesterController`, `ExaminationConfigurationController` | `ExaminationConfigurationPage.vue` | `BatchEightWorkspaceTest.php`, `src/pages/ExaminationConfigurationPage.test.ts` | VERIFIED IN CODE |

Execution evidence for this register (same machine, same cleanup commit state): backend Feature suite
**213 passed (1938 assertions)** plus Unit suite **5 passed (13 assertions)**; frontend **30 Vitest files /
144 tests passed**, `vue-tsc --noEmit` exit 0, production build exit 0 (index bundle 198.58 kB / 73.48 kB gzip);
**73 migrations** ran under `migrate:fresh --seed --env=testing --force`; `route:list` shows **164 routes**
with zero missing controllers and zero pool routes.
