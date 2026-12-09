# Batch 11 grading and result workflows

This continues the exact delivered Batch 10 application. It adds no schema or package. Existing backend grading/result mathematics, locking, audit and independent-review rules remain authoritative. The original 38 requirement statements are retained. Whole-system acceptance and production deployment verification remain Batch 12.

## Pages and prerequisites

| Route | Screen | Required read capability |
| --- | --- | --- |
| /grading | Closed-script queue | grading.view in the examination’s effective scope |
| /grading/attempts/:id | Frozen answer script, marking/correction and history | grading.view in that exact scope |
| /results | Closed-attempt result queue | results.view in the examination’s effective scope |
| /results/attempts/:id | Result context, calculation and version history | results.view in that exact scope |
| /result-versions/:id | Selected version, review/publication and review history | results.view in that exact scope |
| /student/results | Own active publication list | student_results.view SELF and student profile |
| /student/results/:id | Own active published result, using stable results.id | Same SELF ownership check |

The screens need their read capabilities; mutation capabilities are checked independently. A write grant does not automatically grant script/result/key/identity read access. Navigation and route guards use effective role/direct grants, not role-name branches. A result-only reader can land directly in Result workspace without dashboard, monitoring or examination-authoring permissions. Grade/result writes require their exact separate grant and matching scope. Server hints improve usability; every write reauthorizes under the existing transaction locks.

## 1. Discover a closed script

Open Grading workspace. The paginated queue contains submitted/auto_submitted attempts with a submission timestamp in grading.view scope. Live/voided attempts do not enter this queue. It shows frozen examination metadata and grade coverage, not a score guessed from response-record counts.

Student identity appears only when the same actor’s separate students.view scope covers that student. Otherwise it reads Identity restricted. The queue never discloses answers, keys or feedback. Result metadata and result links also require the exact results.view scope, independently of grading.view.

Open script. Question navigation preserves the frozen question order, prompt, maximum mark and saved response. True/false false is shown as False, not unanswered. Partial matching pairs, selected choices and exact saved text are rendered as escaped text. Long answers have a contained reading area. This is read-only answer content; staff cannot modify student responses here.

Pinned answer keys are not fetched automatically. Reveal pinned answer keys appears only with separately scoped question_bank.keys permission for that bank question; it requests the exact pinned version. The key endpoint rechecks that permission. Hide clears the local key view; changing questions/reloading/unmounting also disposes it. Script permission alone must never imply key permission.

## 2. Mark manual answers

The page reports configured marking mode and the current grade revision. Initial manual marking is available for short answer, essay and manual matching only, with grading.manual for that attempt. A cleared/blank subjective answer still needs deliberate assessment under the actual marking policy; no automatic zero or AI interpretation is invented.

Enter a nonnegative decimal string with up to four decimal places, at most the pinned paper-question maximum. No commas, exponent notation or floating-point total calculation is used. Feedback is optional, at most 10,000 characters. Prepare grade validates the draft; Confirm grade sends one request using the displayed attempt_question_id and original expected_grade_revision. The bank question ID and bank version ID are never substituted for the attempt identity.

Successful recording reloads authoritative state. Existing manual marks cannot be edited in place through initial marking. Supported objective questions normally have automatic grades from submission/expiry. Fill missing objective grades offers a separate confirmation and grading.auto check for legacy/retry cases; it fills missing supported objective marks and preserves existing grades, including manual corrections. Its existing_grades_preserved counter describes supported objective grades; manual questions are a separate API counter and their existing marks remain unchanged.

## 3. Append a correction and inspect history

An existing manual or objective grade can be corrected only with grading.override in the same examination scope. The form shows its current revision, score, method and feedback. Enter the new mark, optional feedback and a mandatory reason of at most 3,000 characters. Prepare correction and Confirm correction append the next grade revision. Earlier marks remain immutable. Reasons are audited separately; avoid answer keys/private script content in free-form audit reasons.

View grade history loads paginated revision numbers, scores, methods, timestamps, actor IDs and marking feedback from the authorized history endpoint. Correction reasons remain in separately authorized audit history rather than being fabricated into the grade-history DTO.

If another marker saves first, 409 keeps the draft and its original expected revision, disables another write and asks for deliberate Reload script. Reload asks before discarding the unsaved form and loads the recorded state. Nothing silently increments a revision or rebases a mark. A network/5xx failure has an uncertain outcome: writes pause until an explicit reload/history inspection establishes what committed. No automatic marking retry is issued.

Changing questions, reloading or leaving warns about an unsaved/pending draft. A busy write blocks ordinary route changes. Mandatory login/forbidden redirects bypass that warning. Drafts are memory-only and can be lost on reload/device failure; there is no localStorage/IndexedDB copy of private answers or marks.

## 4. Calculate a result version

Open Result workspace, then Open result history for the closed attempt. This queue uses results.view directly and does not require grading.view, attempts.view or examinations.view. Result-only actors receive no script content. Open answer script is conditional on its own exact grading.view scope.

The context shows the latest calculated version and any active publication. Calculate result version requires results.calculate. Confirmation sends only the observed latest expected_version_no, zero before any version. Every frozen paper question must have a current valid grade. The server selects immutable grade inputs and derives exact decimal totals; the browser sends no total, percentage, weight, scale, grade IDs or reviewer identity.

An unchanged current draft may be returned instead of creating a duplicate. A changed/latest-reviewed state creates a new draft. Stale expected versions return 409, pause further calculation and require explicit history reload; uncertain responses also require inspection before retry. Never increment the token automatically.

Totals display server strings: raw marks, paper maximum, displayed percentage, weighted percentage-point contribution and configured grade label. Percentage/weight use the examination’s pinned rounding rule. Grade-band selection uses the exact ratio, so a rounded display near a threshold can differ from the selected band. No configured scale means No configured label. A result represents one attempt; no best/latest/average-retake or whole-course aggregation policy is introduced.

## 5. Submit and independently review

The latest draft with current grade inputs can be submitted by results.calculate. The selected version’s status is captured when its confirmation opens; the request uses that original expected_status.

A different authorized actor with results.review can approve, reject or request changes. Rejection/request changes require comments, maximum 5,000 characters; approval comments are optional. The calculator and every selected manual grader/corrector are excluded, including administrators. An automatic engine’s audit trigger actor is not a selected manual grader. An excluded user sees the independent-review explanation instead of a review action.

Review decisions are retained history. A rejected version needs a new calculation and fresh independent review; it cannot be edited back to a draft. View review history paginates decisions, reviewer IDs, comments and timestamps. No comments render as HTML.

If grade revisions change after calculation/approval, source_grades_current becomes false. Submit/review/publish hints disappear, and the server still refuses stale progression. Old pinned totals do not mutate. The page directs an authorized calculator to prepare a new version.

A 409 workflow-status conflict keeps the typed review comments/revocation reason and original status token, disables another write and requires deliberate Reload result version. No automatic retry or state-token update occurs. An uncertain network/5xx response also blocks another write pending inspection. 422 errors remain visible for correction; 419/429 errors use the existing shared session/rate-limit guidance without automatic write replay.

## 6. Publish, replace or revoke

Publish approved result needs results.publish, the latest approved version, valid independent approval and current exact grade inputs. Its confirmation identifies the examination, attempt and version. Publication is an explicit action, never a consequence of marking/calculating alone.

An already active older snapshot remains visible to the student while corrections/new drafts are prepared. Publishing its independently approved replacement atomically revokes the old publication, retains its history and activates the new snapshot. No interval intentionally exposes a draft. Reopening a historical version shows that it is retained and may still be active while a newer draft is pending.

Revoke publication needs results.revoke and a reason of at most 3,000 characters. An older active publication may be revoked even with a newer calculated draft. Revocation removes that publication on subsequent student reads and never falls back to another revoked version. Its version returns to approved but cannot be published again: the retained publication record requires a new calculated version and independent review. The page explains this and does not offer republishing.

Every mutation rechecks active actor/auth_version, scope, state and relationships inside the existing attempt-serialized transaction. A failed audit rolls back the mutation. UI capability hints can become stale; they do not replace these checks.

## 7. Student results

My published results shows only the signed-in student’s active publications. Open the stable result ID, not the result-version or attempt ID. Cards and detail use the public DTO only: examination code/title, attempt/version number, server-derived totals/label/weight/rounding and publication time. They never request scripts, keys, staff versions, grading feedback, inputs, review comments or staff identities.

Lists/detail refresh every 30 seconds while visible and on returning to the tab, with an explicit refresh button. A replacement updates the same stable result URL. A revoked/not-owned/hidden publication yields 404; the previous totals are cleared and an availability message appears. Other read failures also remove previously displayed records rather than presenting a stale snapshot as current. Publication revocation cannot erase information a user has already seen; availability is rechecked on requests, not pushed instantly to every browser.

The result of a historically completed course enrollment remains owned by the student under the existing backend rules. Active account/session, SELF capability and eligible attempt ownership still apply. Attempt history receipts remain separate from published-result access.

## Privacy, accessibility and remaining work

Protected read failures clear displayed data. Marking/workflow 401/403/404 failures clear the local private form/result context and require verification of current access; mandatory security redirects remain available even with a dirty editor. Late asynchronous responses after disposal are ignored. No new auth/token store is introduced.

Labeled controls, keyboard-accessible confirmations, fieldsets, live feedback, contained long text/tables and 390px layouts are supplied. They are not a WCAG certification. Batched discovery metadata and grouped latest-grade checks avoid per-row/page growth in the new paths; this is not a production load result. Batch 12 still covers deployment, capacity, recovery drills, cross-browser/accessibility and university acceptance against the actual FR/NFR register.

See BATCH11_API_ACCESS.md and BATCH11_VERIFICATION.md. Original backend contracts remain in BATCH5_API.md/BATCH5_ACCESS.md; earlier delivery/recovery guides remain applicable.
