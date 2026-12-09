# Batch 8 workflow guide

## Access and navigation

The sidebar adds Academic administration, Accounts & profiles, Admissions & enrollments and Question bank. Each hub displays only resources whose view capability is present. All 14 individual academic resource routes are lazy loaded; the router checks the specific `.view` capability. `/accounts` additionally requires global `users.view`. A view permission never implies manage or key permission. Dynamic role and direct grants are both respected; no actor name is hardcoded as an authorization shortcut.

A user may have a global view grant and a unit-only manage grant for the same resource. List/detail responses now include record-specific `capabilities`; edit/removal controls use those flags. Create controls use the actual create rules: profiles, admissions and academic periods require global management. A new college also requires global academic-unit management, while a department can be created beneath an authorized college. The server rechecks scope, state, active relationships and historical constraints inside existing transactions.

## 1. Establish the academic structure

Use institution-approved values; none are supplied as real Wollo University records.

1. Academic units: create a college with no parent. Create a department with the college as its parent. Supported types remain college and department.
2. Programs: select the owning academic unit, code, name and active state.
3. Academic years: enter the approved code and ordered start/end dates.
4. Semesters: select the year and dates that fall inside that year. Dates use ISO `YYYY-MM-DD`; these are calendar dates, not exam timestamps.
5. Courses: enter the owning unit, code, name and active state.
6. Program curriculum: link the program and each existing course.
7. Sections: select the program, section code and cohort year. Do not invent a calendar conversion; use approved values.
8. Course offerings: choose a curriculum course, section and semester. Set active or closed. A course outside the section’s program curriculum is refused.

The academic hub links all eight resources. List pages provide pagination, page size, ordering, supported search and ID/status filters. Foreign references use readable authorized labels where available; otherwise the record’s already-visible foreign ID remains explicit. Forms use paginated selectors with manual search where the API supports it, so records beyond the first page remain selectable. Relationship labels never reveal a related record that the actor cannot independently read.

## 2. Create accounts and academic profiles

1. Open Accounts & profiles → User accounts. Global account managers can create a name/email/password and active state. Passwords must meet the existing server rule: at least 12 characters with upper/lowercase, numbers and symbols. No default password is shipped.
2. Create Student profiles or Instructor profiles by selecting the active account and entering its approved student/employee number. The profile ID is the existing `user_id`, not a separate auto-increment person identity.
3. Return to that account’s details. An actor with global `access.view` can read role assignments; global `access.manage` can add/remove them. The role dropdown uses the server’s allowed scope modes. For unit scope, add the relevant units; for self/assigned scope, the required profile must already exist.
4. Role capabilities and direct grants remain managed in the existing Access management page. Creating a profile does not silently grant a role. Removing one grant does not deny permissions still supplied by another role/direct grant.
5. Authorized account managers may edit/deactivate accounts; separately authorized credential managers may reset passwords with explicit confirmation. Existing server protections and session invalidation remain in force.

Read-only students/instructors can view only records admitted by their own existing scopes. They do not receive account administration or profile-edit rights merely because they can view a profile.

## 3. Admit and enroll students

1. Program admissions: choose an existing student, program and entry year. New admissions require global `program_enrollments.manage`. Existing admissions can be completed or withdrawn by authorized scoped managers.
2. Section memberships: choose the active program admission, a section from that same program and a semester.
3. Course enrollments: select the matching offering and student. The server requires the student’s active admission and that semester’s section membership for the offering’s section. Duplicate links are refused. Existing enrollments can become withdrawn or completed while preserving history.
4. Instructor assignments: select an active offering and instructor. Change this fixed association by explicitly removing/recreating it with appropriate authority.

Fields whose identity is always immutable are omitted from edit payloads and shown as fixed values. Conditionally historical fields remain editable, but server rules refuse invalid changes. Referenced core records use active/closed/withdrawn/completed states. Removal is offered only for the five API-supported cases: unused academic year, unused semester, curriculum association, section membership and current instructor assignment. Referential or exam guards may still refuse removal. Confirmation precedes removal, and conflicts keep the open form.

## 4. Organize the question bank

1. Create a category under a visible active course. Optionally select a parent category in the same course. The backend rejects cross-course parents and cycles. Existing category course ownership cannot be retargeted.
2. Switch between Categories and Questions. Both lists are paginated and can be filtered by course ID; question status can be active or archived. Categories show their course and optional parent IDs; questions show a prompt summary, current version and category ID.
3. Create question: choose a category first. That choice remains fixed for the open editor; close and reopen to choose another category.

## 5. Author each supported type

| Type | Required authoring elements |
| --- | --- |
| Multiple choice (`mcq`) | Prompt, 2–20 nonempty options, correct option(s); enable multiple answers for more than one correct key. |
| True/false (`true_false`) | Prompt and an explicit true or false key. False is retained as a boolean. |
| Matching (`matching`) | Prompt, 2–50 left and right items, exactly one right mapping for each left item, optional right reuse, manual/exact-pairs/per-pair grading. |
| Short answer (`short_answer`) | Prompt and optional examiner guidance; manual grading. |
| Essay (`essay`) | Prompt and optional examiner guidance; manual grading. |

The editor supplies add/remove controls for options/items, mapping selectors, preview and maximum text lengths matching the backend. Removing a right matching item clears/remaps affected positions. Only fields compatible with the selected type are sent. Prompt and explanation are plain text; HTML is escaped, not rendered. Preview omits answer keys and examiner guidance.

## 6. Read, revise and archive

- View question loads its version metadata and selected version using the existing view endpoint. Version URLs use the **version row ID**, while concurrency uses `expected_version_no`; these are different values.
- Reveal answer keys uses the separate `question_bank.keys` endpoint only after explicit action. Keys and explanation are not taken from ordinary question/version responses. Switching versions or hiding keys discards the visible key DTO.
- Revise latest version requires record-specific revise authority and key access, so the editor can preserve the complete existing key. A manage grant alone never grants key reads. Authorized authors without key access can still create questions; an access manager must review key grants before prefilling revisions.
- Revision always starts from the latest version, even if an older version is currently displayed. Saving supplies its original `expected_version_no`. A concurrent revision returns 409 and retains the unsaved draft; close after copying/reviewing your changes, reload and reopen the latest version to resolve it. There is no silent overwrite or automatic retry.
- Archiving requires confirmation, hides further revision action and retains existing examination-paper references. The existing API has no unarchive operation.

## Form, failure and accessibility behavior

Academic/account/question editors ask before discarding dirty forms on route departure and use browser unload protection. Category route departure asks before discarding an open category form. Save buttons disable during requests. Validation/conflict/network errors preserve current data and allow deliberate retry; there is no automatic mutation retry. Labels, keyboard-operable native controls, visible focus, page headings, status/error announcements and reduced-motion loading skeletons are included. Tables scroll inside their panels on narrow screens.

401/403 handling continues through the existing authentication/interceptor lifecycle. A 403 can redirect to the restricted page; stale UI permission hints cannot authorize a request. If a referenced list’s read capability is absent, the selector explains the missing access and the academic form does not save until references can be selected. Assign only justified read capabilities rather than silently widening access.

## Remaining work

Batch 9: examination creation/configuration, paper preparation, eligibility and review/publication Vue screens. Batch 10: student timed examination and staff monitoring Vue screens. Batch 11: grading, result review/publication and student-result Vue screens. Batch 12: complete FR/NFR journey acceptance, deployment and university UAT. This batch neither changes grading thresholds nor invents institutional policies.
