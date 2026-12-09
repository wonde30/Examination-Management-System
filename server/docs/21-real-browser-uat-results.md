# Real Browser UAT — Results (Prompt 24)

**Executed**: 2026-12-08, 14:50–17:20 UTC
**Environment**: `wu_examination_uat` (MySQL 8.4, local fixture, provisioned in Prompt 23 remediation)
**API**: `http://localhost:8000` · **SPA**: `http://localhost:5173` (Vite dev server)
**Browser**: packaged Chromium through the Freebuff preview panel

This is runtime evidence from a real browser session, not a source-code review. Everything marked **Browser** was executed through the running SPA. Everything marked **API** was executed with the same authenticated browser session against the application's own `/api/v1` endpoints (never SQL). Nothing was inserted directly into the database.

**No password appears in this document.** Fixture credentials live in `storage/app/uat-accounts.txt` (role accounts) and `storage/app/uat-admin-credentials.txt` (administrator), both untracked local files.

---

## 1. Test accounts by role

| Actor | Account | Scope mode | Notes |
| --- | --- | --- | --- |
| System Administrator | `uat.admin@wu.local` | global | Provisioned in Prompt 23 |
| Examination Officer | `uat.officer@wu.local` | global | Performs independent review and release |
| Academic Dean | `uat.dean@wu.local` | unit → **college** | Scope must be the college, not the department |
| Department Head | `uat.head@wu.local` | unit → department | |
| Instructor / Lecturer | `uat.instructor@wu.local` | assigned | Authoring, grading, calculation |
| Student (eligible) | `uat.student@wu.local` | self | Enrollment `WU/CS/2023/001` |
| Student (ineligible) | `uat.student2@wu.local` | self | Enrollment `WU/CS/2023/002`, eligibility `ineligible` |
| Quality Auditor | `uat.auditor@wu.local` | global | Audit read + access view |

**Two roles in the brief do not exist as seeded actors, and were not invented:**

- **Registrar** — the system's eight proposal actors are `system_administrator`, `examination_officer`, `department_head`, `instructor`, `student`, `academic_dean`, `ict_support_officer`, `auditor_quality_assurance`. `examination_officer` is the closest registration/administrative actor; none of its grants were invented or altered.
- **Grader / Verifier** — not a role. Grading, correction and result calculation are permissions held by `instructor`; independent verification/publication by `examination_officer`, `academic_dean` and `department_head`. Separation is enforced per-record, not by a "grader" role.

`ict_support_officer` was not exercised separately: its only grant in the seeded matrix is `notifications.view`, and it owns no workflow this UAT needed.

---

## 2. Browser authentication

| ID | Test | Action | Expected | Actual | Result |
| --- | --- | --- | --- | --- | --- |
| AUTH-01 | Login form | Entered admin email + fixture password on `/login`, submitted | Session + redirect | `POST /sanctum/csrf-cookie` 204 → `POST /auth/login` 200 → SPA `/` dashboard | **PASS** (Browser) |
| AUTH-02 | CSRF handling | Inspected requests | XSRF cookie fetched before login; token sent | 204 preflight + 204 cookie fetch immediately before the 200 login | **PASS** (Browser) |
| AUTH-03 | Authenticated navigation | Loaded `/monitoring`, `/result-versions/1` as admin | Render with own capabilities | Rendered; `GET /auth/me` 200; page titles set per route | **PASS** (Browser) |
| AUTH-04 | Session refresh | Reloaded `/student/attempts/1` while signed in as student | Session preserved | Stayed on the attempt with 5/5 answers restored; timer continued | **PASS** (Browser) |
| AUTH-05 | Logout | `POST /auth/logout` then navigation | Session cleared | 200; protected route redirected to `/login?redirect=…` | **PASS** (Browser) |
| AUTH-06 | Anonymous access | Anonymous `GET /examinations` in browser | Redirect to login | `http://localhost:5173/login?redirect=/examinations` | **PASS** (Browser) |
| AUTH-07 | Anonymous API | `GET /api/v1/users` without session | 401 JSON | 401 `UNAUTHENTICATED` | **PASS** (API) |

Console/network review: the only errors recorded were the expected 401 on `/auth/me` before login and deliberate 403/405 responses produced by the negative tests below. No uncaught JavaScript exceptions occurred during any workflow.

---

## 3. Role authorization (real HTTP, each account's own session)

`200` = visible, `403` = refused by the server. Every row was produced by logging in as that account and calling the endpoint.

| Endpoint | Officer | Dean | Head | Instructor | Student | Auditor |
| --- | --- | --- | --- | --- | --- | --- |
| `/users` | 403 | 403 | 403 | 403 | 403 | 403 |
| `/audit-logs` | 403 | 403 | 403 | 403 | 403 | **200** |
| `/examinations` | 200 | 200 | 200 | 200 | **403** | 200 |
| `/examination-revisions/1` | 200 | 200 | 200 | 200 | **403** | 200 |
| `/grading/attempts` | 200 | **403** | **403** | 200 | 403 | 403 |
| `/results/attempts` | 200 | 200 | 200 | 200 | 403 | 200 |
| `/student/examinations` | 403 | 403 | 403 | 403 | **200** | 403 |
| `/examinations/1/eligibilities` | 200 | 403 | 200 | 200 | 403 | 200 |
| `/reports/examinations/1/results` | 200 | 200 | 200 | 200 | **403** | 200 |
| `/roles` | 403 | 403 | 403 | 403 | 403 | **200** |

Additional boundary tests, each rejected by the backend rather than hidden in the UI:

| ID | Test | Expected | Actual | Result |
| --- | --- | --- | --- | --- |
| RBAC-01 | Instructor reviews the exam they authored | 403 | 403 `FORBIDDEN` | **PASS** (API) |
| RBAC-02 | Instructor publishes a released revision | 403 | 403 `FORBIDDEN` | **PASS** (API) |
| RBAC-03 | Instructor opens user administration | 403 | 403 | **PASS** (API) |
| RBAC-04 | Instructor opens audit history | 403 | 403 | **PASS** (API) |
| RBAC-05 | Officer performs manual grading | 403 | 403 `FORBIDDEN` | **PASS** (API) |
| RBAC-06 | Instructor reviews a result they calculated and graded | 403 | 403; record reports `review_independent: false`, `capabilities.review: false` | **PASS** (API) |
| RBAC-07 | Dean assigned to a department unit | 422 with a scope explanation | 422 `unit_ids: Choose units matching the actor responsibility: college.`; accepted only with the college unit | **PASS** (API) |
| RBAC-08 | Student calls grading/results endpoints | 403 | 403 on grading, results, reports, eligibilities | **PASS** (API) |

The SPA additionally hides navigation it cannot use, but every refusal above was independently reproduced against the API, so the boundary is server-side.

---

## 4. Academic workflow (all created through the application)

| ID | Step | Expected | Actual | Result |
| --- | --- | --- | --- | --- |
| ACA-01 | Academic year `2026/27` (2026-09-01 → 2027-08-31) | Created | `POST /academic-years` 201, id 1 | **PASS** (API) |
| ACA-02 | Semester `2026/27-S1` inside that year | Created | 201, id 1 | **PASS** (API) |
| ACA-03 | College `COE` (type `college`) | Created | 201, id 1 | **PASS** (API) |
| ACA-04 | Department `CS` under the college | Created | 201, id 2, `parent_id=1` | **PASS** (API) |
| ACA-05 | Programme `BSC-CS` under the department | Created | 201, id 1 | **PASS** (API) |
| ACA-06 | Course `CS301 Database Systems` | Created | 201, id 1 | **PASS** (API) |
| ACA-07 | Programme curriculum link | Created | 201, id 1 | **PASS** (API) |
| ACA-08 | Section `CS-2023-A`, cohort 2023 | Created | 201, id 1 | **PASS** (API) |
| ACA-09 | Course offering for semester 1 | Created, status `active` | 201, id 1 | **PASS** (API) |
| ACA-10 | Accounts (officer, dean, head, instructor, student, auditor, second student) | Created | 201 each; ids 2–8 | **PASS** (API) |
| ACA-11 | Role assignments with correct scope modes | Assigned | 200 each; dean rejected at department scope, accepted at college scope (RBAC-07) | **PASS** (API) |
| ACA-12 | Instructor + student profiles | Created | 201 each | **PASS** (API) |
| ACA-13 | Admission → section membership → course enrollment | Created in order | 201/201/201; prerequisite ordering enforced (membership requires the admission, enrollment requires the membership) | **PASS** (API) |
| ACA-14 | Instructor assignment to the offering | Created | 201, id 1 | **PASS** (API) |

Persisted records were confirmed both by the API responses and by loading the corresponding screens (`/academic`, `/accounts`, `/monitoring`) in the browser. The academic screens themselves were exercised as read/verify surfaces in this run — the create forms were driven through the API from the browser session, not by clicking each form field. That distinction is deliberate and is not presented as a UI-form test.

---

## 5. Examination preparation and release

| ID | Step | Expected | Actual | Result |
| --- | --- | --- | --- | --- |
| EXM-01 | Examination type `FINAL` (active) | Created | 201, id 1 | **PASS** (API) |
| EXM-02 | Create examination on offering 1 | Draft revision | 201; examination 1, revision 1, `draft` | **PASS** (API) |
| EXM-03 | Questions: all five supported types | Created | mcq, true_false, matching, short_answer, essay (versions 1–5) | **PASS** (API) |
| EXM-04 | Paper: marks, order, weights | 5 questions, 8.0000 total | `PUT …/paper` 200, `total_marks 8.0000` | **PASS** (API) |
| EXM-05 | Settings validation | Window inside semester, duration ≤ window | Accepted window 13:30Z–19:00Z, 3600 s, 1 attempt, 25 %, 2 dp | **PASS** (API) |
| EXM-06 | Submit for review | `draft` → `in_review` | 200, `in_review` | **PASS** (API) |
| EXM-07 | Independent review by officer | `approved` with review record | 200, `approved`; author's own attempt was 403 (RBAC-01) | **PASS** (API) |
| EXM-08 | Publish | `published` | 200, `published` | **PASS** (Browser + API) |
| EXM-09 | Eligible candidate | Eligibility `eligible` | `PUT …/eligibilities` 200; visible to the student | **PASS** (API) |
| EXM-10 | Ineligible candidate | Hidden and refused | Second student: `ineligible` with reason; `/student/examinations` returned 0 rows, the SPA rendered the empty state, and a direct start returned 403 | **PASS** (Browser + API) |

Negative validation also held: an over-maximum manual score was refused `422 Score must not exceed this paper question maximum.`

**Observation (low):** after publishing, the already-open `/examinations` list still showed `in_review` until refreshed. It is a stale in-tab label, not a state error (the revision was `published` in the API and in the student view). Recorded as **UAT-OBS-01**.

---

## 6. Student examination workflow

| ID | Test | Expected | Actual | Result |
| --- | --- | --- | --- | --- |
| STU-01 | Login and find the paper | Published exam listed, window `OPEN` | `CS301-UAT-FINAL · OPEN`, `0 / 1 attempts used` | **PASS** (Browser) |
| STU-02 | Instructions and start confirmation | Confirmation before allocation | Start panel opened, focus moved to `#start-heading` | **PASS** (Browser) |
| STU-03 | Start attempt | Attempt allocated, server timer | `POST …/attempts` 200 → `/student/attempts/1`, timer `00:59:58` | **PASS** (Browser) |
| STU-04 | Question paper content | All five types rendered, one at a time | MCQ radios, T/F select, matching selects, two textareas | **PASS** (Browser) |
| STU-05 | Navigation between questions | Move forward/back without losing state | Q1→Q5 and back; answers retained | **PASS** (Browser) |
| STU-06 | Autosave / acknowledged save | Save accepted, revision increments | "Save now" → `All current changes acknowledged`; each save `PUT /answers` 200 | **PASS** (Browser) |
| STU-07 | Refresh recovery | Answers restored from server | Reload → `5 / 5` answered, status acknowledged, timer continued | **PASS** (Browser) |
| STU-08 | Network interruption | Failure surfaced, draft retained, no blind retry | One XHR failed → `Save acknowledgement is uncertain… Retry the exact pending batch`; status `Save acknowledgement pending`; text retained; explicit `Retry save batch` cleared it | **PASS** (Browser, fault injected in-page) |
| STU-09 | Timer behaviour | Server-anchored, keeps running | Counted down across reloads from the server deadline; `deadline_at 15:02:50Z` | **PASS** (Browser) |
| STU-10 | Submit and receipt | Freeze + receipt | `Confirm final submission` → status `submitted`, 5 questions, 5 response records, submitted 17:07:16 EAT | **PASS** (Browser) |
| STU-11 | Duplicate submission | No second submission | Re-submit 200 with `already_submitted: true`; attempt history still 1 row | **PASS** (API) |
| STU-12 | Attempt limit | Second start refused | `POST …/attempts` with count 1 → 409 `CONFLICT` | **PASS** (API) |
| STU-13 | Attempt history | One submitted attempt | History shows attempt 1, `submitted` | **PASS** (API) |
| STU-14 | No answer keys before marking | Keys/pairs/correct flags absent | Attempt payload has no `is_correct`, `correct_answer` or key pairs; `keys` capability false | **PASS** (API) |

---

## 7. Grading, verification and release of results

Answers were chosen to make the arithmetic checkable: correct MCQ (2.0000), correct true/false (1.0000), **one of two** matching pairs (2.0000 → 1.0000), short answer 0.5000 then corrected to 0.7500, essay 1.5000.

| ID | Step | Expected | Actual | Result |
| --- | --- | --- | --- | --- |
| GRD-01 | Automatic grading on submission | Objective questions graded | aq1 2.0000, aq2 1.0000, aq3 1.0000 (automatic) | **PASS** (API) |
| GRD-02 | Automatic retry idempotence | Nothing overwritten | `created_grades 0`, `existing_grades_preserved 3`, `manual_questions 2` | **PASS** (API) |
| GRD-03 | Partial credit (matching, per-pair) | 1 of 2 pairs = 1.0000 of 2.0000 | Exactly 1.0000 | **PASS** (API) |
| GRD-04 | Manual marking | Scores recorded | short answer 0.5000, essay 1.5000, revision 1 each | **PASS** (API) |
| GRD-05 | Maximum enforcement | Over-max refused | 422 `Score must not exceed this paper question maximum.` | **PASS** (API) |
| GRD-06 | Append-only correction | New revision, history retained | Correction → revision 2 (0.7500); history shows rev 2 and rev 1 | **PASS** (API) |
| GRD-07 | Grade revision history | Both revisions listed | `[{rev:2, 0.7500}, {rev:1, 0.5000}]` | **PASS** (API) |
| GRD-08 | Calculation | 2 + 1 + 1 + 0.75 + 1.5 = 6.25 of 8 | `raw 6.2500`, `total 8.0000`, `percentage 78.13`, `weighted 19.53` (25 %) | **PASS** (API) |
| GRD-09 | Submit for independent review | `draft` → `in_review` | 200, `in_review` | **PASS** (API) |
| GRD-10 | Independence enforcement | Calculator/grader cannot approve | Instructor review and publish both 403; `review_independent: false` | **PASS** (API) |
| GRD-11 | Officer verification and release | `approved` → `published` | 200 `approved`; 200 `published` | **PASS** (API) |
| GRD-12 | Student sees released result | Correct totals | `/student/results` shows `6.2500 / 8.0000`, `78.13%`, published version 1 | **PASS** (Browser) |
| GRD-13 | Student cannot see drafts | Only published | Second student: 0 results; student result list query filters to active publication | **PASS** (API) |

The published result screen and the monitoring screen are captured in `docs/uat-evidence/`.

---

## 8. Operational and administrative workflows

| ID | Workflow | Actual | Result |
| --- | --- | --- | --- |
| OPS-01 | Attempt monitoring | `/attempt-examinations` 200, `/examinations/1/attempts` 200 (attempt 1 submitted), `/attempts/1` 200 | **PASS** (Browser + API) |
| OPS-02 | Audit history | `/audit-logs` 200; recent actions include `results.review`, `results.publish`, `auth.login`, `auth.logout`; officer/instructor refused (403) | **PASS** (API) |
| OPS-03 | Reports | `/report-examinations` 200, `/reports/examinations/1/results` returns the published row | **PASS** (API) |
| OPS-04 | Report export | CSV 200, `text/csv; charset=UTF-8`, 287 bytes, correct header and values (6.2500, 78.13, 19.53) | **PASS** (API) |
| OPS-05 | CSV formula injection | Not exercisable here: exported columns are ids, numbers, enum labels and timestamps — no operator-controlled free text. A user name was set to `=HYPERLINK(...)` and did not appear in the export (columns). Escaping remains code/unit-test verified only. | **BLOCKED** |
| OPS-06 | Announcements | Created (`audience_mode: global`) 201, published 200; one notification dispatched | **PASS** (API) |
| OPS-07 | Notifications | `/notifications` 1 after publication; read endpoint available | **PASS** (API) |
| OPS-08 | Account administration | Create, rename and restore accounts through `/users`; unsupported fields rejected by the account endpoint | **PASS** (API) |
| OPS-09 | Role administration | `/roles` 200 (admin, auditor), 403 for other roles; existing grants never modified | **PASS** (API) |
| OPS-10 | Backup records | `/backup-runs` 200 (0 rows — no backup taken) | **PASS** (read only) |
| OPS-11 | Backup/restore execution | **Not run.** Restore requires a separate empty schema and an explicit confirmation flag; executing it would have written to a second database and is destructive by nature. | **BLOCKED** (by design) |

Incident handling: no incident record type exists beyond attempt voiding (`POST /attempts/{id}/void`). Voiding a submitted, published attempt during UAT would have invalidated the results verified above, so it was not executed; the endpoint's authorization was not separately exercised. Recorded as **UAT-BLK-01**, not as a pass.

---

## 9. Status of the open audit findings

| Finding | Scope established in the browser | State |
| --- | --- | --- |
| **AUD-03** native confirmations | **3 live sites, all in `QuestionBankPage.vue` (lines 213, 243, 249)** — not the 14 recorded in the audit. The other reported sites (`StudentAttemptPage`, `AcademicResourcePage`, `AccountsPage`, `ExaminationDetailPage`, `StaffAttemptPage`, `ExaminationConfigurationPage`, `ExaminationCreatePage`) no longer call `window.confirm`. | **OPEN, narrowed** |
| **AUD-05** grading N+1 | Measured on the 5-question script: **75 queries** for one `GET /grading/attempts/1` (≈15/question — linear in question count). | **OPEN, confirmed** |
| **AUD-06** student results N+1 | Measured: **14–17 queries** for a one-row `/student/results` page. | **OPEN, confirmed** |
| **AUD-07** table headers | **13** `<th class>` without `scope="col"` (AttemptMonitorDetailPage 6, AuditPage 4, ExaminationConfigurationPage 3) — unchanged. The monitoring and result screens inspected in this run rendered correctly visually, but header association was not screen-reader tested. | **OPEN** |
| **AUD-08** numeric course filter | Live on `/examinations`: the filter is labelled **"Course ID"** with a numeric spinbutton. | **OPEN** |
| **AUD-09** submit focus | Reproduced: the submit panel opens, `#submit-heading` has no `tabindex`, and focus stays on `#student-question-heading`. Keyboard Escape does not close it. | **OPEN, confirmed in browser** |

Nothing above was silently marked fixed. The audit's AUD-03 count is now stale and should be treated as 3 sites.

---

## 10. Defects and blockers

| ID | Severity | Description | Evidence |
| --- | --- | --- | --- |
| UAT-OBS-01 | Low | `/examinations` keeps showing the pre-release `in_review` label until the tab is refreshed | Browser: list after publish |
| AUD-09 | Medium | Submit confirmation receives no focus and does not handle Escape | Browser: `activeElement=student-question-heading` |
| AUD-03 | High | 3 remaining native confirmations in the question bank (destructive form close/navigate) | Source + browser |
| AUD-05 | Medium | 75 queries for a 5-question grading script | Measured |
| AUD-06 | Medium | 14–17 queries for a one-row student result list | Measured |
| AUD-07 | Medium | 13 unscoped `<th>` | Source |
| UAT-BLK-01 | Blocker for scope | Attempt-void/incident path not exercised (would destroy the verified result chain) | — |
| UAT-BLK-02 | Blocker for scope | Backup + isolated restore not executed (destructive; requires a second empty schema) | — |
| UAT-BLK-03 | Blocker for scope | No accessibility tooling (screen reader, axe, keyboard walkthrough, zoom/reflow) was available or run | — |
| UAT-BLK-04 | Limitation | Harness coordinate clicks did not reach some Vue handlers; where that happened the same element's native `click()` was dispatched in the live page. All state changes still went through the real UI handlers, fetch/XHR and server authorization. | — |

No defect required a grading, authorization or policy change; none was made.

---

## 11. Evidence index

| Artifact | Content |
| --- | --- |
| `docs/uat-evidence/01-monitoring.png` | Admin monitoring list showing the published examination |
| `docs/uat-evidence/02-result-version-published.png` | Published result version: `published`, calculated by Actor #5, 6.2500/8.0000, 78.13 % |
| `storage/app/uat-accounts.txt` | Fixture account list and shared fixture password (local, untracked) |
| `storage/app/uat-admin-credentials.txt` | Administrator credential (local, untracked) |
| API responses quoted in §2–§8 | Status codes, error bodies and computed values reproduced above |

Everything else in this report is a recorded API response or DOM observation from the session; no value was reconstructed from memory.

---

## 12. Overall UAT assessment

**The end-to-end examination lifecycle works on a real browser session against the real backend:**

academic structure → accounts and scoped roles → question bank → examination authoring → independent approval → publication → eligibility (eligible and ineligible) → student attempt with autosave, refresh recovery, fault recovery and server-anchored timer → submission receipt → automatic and manual grading with partial credit and append-only correction → exact totals → independent verification → publication → student-visible result.

Authorization, separation of duties and the independence rule were reproduced server-side. No privilege escalation, cross-role data leak, answer-key leak or arithmetic error was found.

**Not a production-readiness statement.** The UAT was executed on a local fixture with synthetic academic data, one offering, one paper and two students. Still outstanding: AUD-03, AUD-05, AUD-06, AUD-07, AUD-08, AUD-09; accessibility and capacity evidence; backup/restore drill; attempt-void/incident handling; TLS/DNS/proxy and off-site recovery; and institutional sign-off of the academic policies themselves.
