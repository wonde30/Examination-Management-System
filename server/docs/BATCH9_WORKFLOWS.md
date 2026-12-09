# Batch 9 examination workflow

## Before creating a paper

Use the Batch 8 academic/profile/enrollment sequence first. The selected offering must have a valid curriculum course, section and semester; academic context must be active. University staff supply approved dates, marks, weights, grading bands and examination names. No operational academic data or grade thresholds are seeded by this batch.

Navigation adds **Examinations** and **Exam configuration**. Both use dynamic capabilities from the existing cookie-authenticated identity. The preparation workspace requires `examinations.view`; creation additionally requires `examinations.manage`. Configuration requires `exam_configuration.view`; writes require GLOBAL `exam_configuration.manage`. Roles and direct grants remain editable through existing access management; no frontend role-name shortcut is added.

## 1. Configure reference values

Open Exam configuration.

- Types: create an approved code/name and active state. Edit a type’s name/active state; its code remains immutable. All list pages have pagination. Inactive types cannot be used for new authoring/release settings.
- Scales: create an institution-approved code/name and ascending grade bands. Labels must be distinct; decimal bounds have up to four places, must be contiguous, and cover zero to 100. Each save creates an immutable scale version. View its exact bands or use Prepare next scale version to prefill a new version under the same code. Existing examinations keep the scale ID they selected.
- Rules: record maximum duration in seconds and maximum attempt limit. Without an institution-configured row, the API’s existing safety caps apply; the screen does not describe those caps as university policy. Tightened rules are rechecked on subsequent authoring/release operations and do not rewrite historical revisions.

The single initial scale band spanning 0–100 is a form boundary template, not an approved grade policy. Staff must supply labels and approved boundaries. Examination form starting values such as one attempt/3600 seconds are editable, not institutional findings.

## 2. Create an examination draft

Open Examinations → Create examination. Choose the offering and an approved unique code, title and student instructions. Select an active examination type and optional exact grading-scale version. Set the availability window, duration, attempt limit, fixed/random question order, positive weight at most 100%, and 0–4 rounding places.

All displayed scheduling inputs use ISO/Gregorian dates and explicitly use **East Africa Time, UTC+03:00**. No Ethiopian-calendar conversion is implied. Conversion does not depend on the workstation timezone. For example 10:00 EAT is sent as 07:00:00Z. Invalid calendar dates are rejected. The backend checks a positive window, duration within that window, dates within the offering semester and operational rules. Concurrency tokens are never parsed as dates.

Save returns a stable examination ID and a separate revision row ID. The workspace opens the latest revision. Code/offering identity and existing reviewed versions cannot be retargeted through draft settings. The list supports bounded search by code or a revision title, course-ID filtering and pagination. Latest summaries contain metadata only.

## 3. Edit draft settings

The Settings tab appears only when the server’s record-specific action hint allows it. It is limited to the latest draft with no recorded attempts. Paper instructions appear only within the actor’s separate `examinations.paper` scope; a metadata-only settings editor omits instructions from its PATCH payload.

Every update sends the exact returned `updated_at` as `expected_updated_at`, including microseconds or explicit JSON null for a legacy null token. A stale token returns 409. Entered values remain in the form; reload deliberately after reviewing/copying your changes. There is no automatic retry of a mutation or hidden overwrite.

## 4. Prepare the exact-version paper

The Paper tab requires record-specific `examinations.paper`. It reads only the question versions already bound to that revision and never calls the answer-key endpoint.

Composition requires draft-management authority and `question_bank.view` in the relevant course-bank scope. A broad metadata grant does not widen either of these scopes. A release/metadata actor lacking bank access may still perform other authorized duties; the UI explains why composition is unavailable.

1. Review existing selected questions and their maximum marks.
2. In the course-filtered bank, select an active logical question. The bank is paginated; later pages remain reachable.
3. Select the exact historical/latest version to preview. Version row IDs differ from human version numbers. No answer keys or explanations are included in this preview.
4. Enter a positive mark with up to four decimals. Add the selected version. Only one version of each logical question may be included, with 1–300 questions total and at most 1,000,000 marks per question.
5. Reorder with labeled up/down controls, remove selections or edit marks. Fixed order follows this list; random delivery uses this saved selection according to the existing attempt backend.
6. Save paper composition. This replaces the complete selection atomically using the revision token. The UI sums decimal marks with integer arithmetic, avoiding floating-point rounding. The backend computes the authoritative total.

Saving does not replace a pinned question with its newest bank version. A concurrent change returns 409 and retains the unsaved composition. Reload revision asks before discarding edits. Reviewed/released revisions are immutable; create the next draft through the prescribed state workflow.

## 5. Decide eligibility

The Eligibility tab is shown only within that examination’s own eligibility view/manage scope. The list is paginated. Authorized managers select a course enrollment filtered to the examination offering, choose eligible/ineligible, and enter a reason. Ineligible decisions require a reason. Review the change, then explicitly confirm it.

Eligibility belongs to the stable examination identity across its revisions. The server rechecks active user/enrollment/admission, matching section/semester and active academic context. An existing decision with recorded attempts is read only and cannot be changed through this endpoint. A student cannot gain preparation access merely by being eligible. This batch introduces no bulk eligibility grant or new eligibility policy.

## 6. Submit for independent review

After saving settings and a nonempty paper, choose Submit for review and confirm. The latest draft becomes in_review and cannot be edited in place.

A **different authorized reviewer** opens the revision, reads the exact paper and selects Record independent review. Approve, request changes and reject are supported. Nonapproval needs comments. Review history is append-only and available through the paper-read boundary. Creators and recorded settings/composition/clone editors cannot review their own revision, including administrators.

This UI offers informed review only when both the review capability and paper-read scope apply. An actor with only a review grant can still use the existing independently authorized API, but must obtain the appropriate paper-read grant to review in this workspace. No implicit paper or key grant is created.

If changes are requested or rejected, the revision becomes rejected. Its authorized author can confirm Create next draft revision. This copies the exact bindings into the next draft, supersedes the source revision and preserves its prior content/review history. Modify and resubmit the new draft for a new independent review. If the creator later edits through another grant, that edit still prevents self-review.

## 7. Schedule and publish

Only record-specific release authority sees the available commands. Each command displays its consequences and requires explicit confirmation with the current revision token.

| Command | Existing server behavior |
| --- | --- |
| Schedule | Requires latest independently approved revision, no attempts, a nonexpired window and future start. |
| Publish | Requires latest approved/scheduled/unpublished revision, approval record, no attempts and a nonexpired window. |
| Unpublish | Allowed for scheduled/published revisions with no attempts. |
| Create next draft | Allowed for latest rejected/approved/unpublished revisions; any attempt anywhere in the examination blocks cloning. |
| Cancel | Closes a latest nonclosed revision with no attempts; history remains. |

Current rules/active academic context are revalidated by the existing release service. Scheduled does not silently change its stored status to published. Existing student backend access still depends on released state, server time window, eligibility and attempt limits. Publication does not bypass a future start time. Attempt-bearing changes must use the appropriate later monitoring workflow; this screen cannot rewrite a student’s historical paper or responses.

## 8. Review history and restricted actors

Use the revision selector to inspect historical metadata, paper and review history where authorized. Historical revisions expose no changing action. Action hints come from each exact capability’s scope, not a union with unrelated global grants. Broad view plus unit manage/release must remain unit-limited.

Metadata-only deans/auditors see permitted metadata without instructions, questions or review comments, and the SPA does not fetch paper endpoints for them. Student and default ICT actors have no preparation access. Existing operations, access management, academic, question-bank and recovery routes remain included.

## Error, draft and accessibility behavior

- 401/403 continue through the existing session/interceptor lifecycle. The server is authoritative even if an old UI hint remains visible.
- 409/422/network errors retain current draft values and expose a deliberate retry/reload path. Commands are never automatically retried.
- Save/command requests disable relevant controls and block route changes while pending. Dirty editor route/tab/revision departure asks before discarding; browser unload protection is included. Drafts live in memory and are not put into localStorage.
- Native labeled controls, visible keyboard focus, heading focus, loading skeletons, empty/error/status feedback, accessible ordering labels and internal table scrolling are included. This is not a WCAG conformance certificate.

No new package or migration is required. Student timed examination/monitoring Vue screens remain Batch 10; grading/result Vue screens remain Batch 11; full university UAT, production load/security/deployment acceptance remain Batch 12.
