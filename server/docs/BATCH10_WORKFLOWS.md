# Batch 10 workflow guide

This continues the exact delivered Batch 9 source. Existing academic administration, question-bank, preparation/review/release, recovery and backend grading/results remain included. No schema or package change is introduced. New screens cover student delivery and staff participation; grade entry/review/results screens remain Batch 11.

## Screen map

| Route | Purpose | Main actions |
| --- | --- | --- |
| /student/examinations | Own scheduled examinations | Paginate schedules; inspect window/attempt count; explicitly start or resume |
| /student/attempts | Own attempt history | Paginate receipts; open a live attempt or closed receipt |
| /student/attempts/:id | Examination workspace | Answer, navigate, save, resolve conflicts, confirm final submission |
| /monitoring | Scoped examination discovery | Paginate examinations authorized by attempts.view |
| /monitoring/examinations/:id | Participation across revisions | View status/deadline/response records and optional visible-tab refresh |
| /monitoring/attempts/:id | Staff receipt | View safe attempt metadata and conditionally confirm an audited void |

Navigation and route guards use effective capabilities from role and direct grants. Student links require SELF delivery.view; allocation additionally needs SELF delivery.start and delivery.respond. An authenticated user without dashboard access lands on the first authorized workspace, including a monitoring-only user. These checks improve navigation; every API still checks current ownership/scope independently.

## Student journey

1. Sign in through the existing Sanctum cookie session. Open My examinations. Upcoming records contain schedule metadata, not the question paper. Schedules refresh every 30 seconds while visible. The server checks release state, eligibility, enrollment, allowed window and configured attempt limit.
2. Start or resume through confirmation. The start request includes the observed attempt count, preventing an unnoticed extra allocation after a stale schedule. Existing live attempts resume their persisted randomized order and deadline. A retake always requires a separate explicit start action; submission never creates one.
3. Read examination instructions, then answer the displayed question. Instructions and content render as escaped text. Navigate using the question buttons or Previous/Next. Entered-response progress means locally nonblank responses, including explicit false; it does not mean correctness or a score. Blank saves and grading response aggregates make receipt response-record counts unsuitable as answered-question counts.
4. Check the saving indicator. Autosave runs every 10 seconds while the workspace is active; navigation also requests a save. Save now requests acknowledgement immediately. A single serialized queue uses optimistic save revisions, at most 50 answers and 1,000,000 encoded bytes per request. Edits made while an earlier save is in flight stay dirty until separately acknowledged.
5. Finish examination freezes editing, waits for every current draft to be acknowledged, then sends the empty final-submit request. A failed/uncertain save prevents submission. If the submit outcome is uncertain, editing stays paused until an explicit status check/retry determines the server result. A terminal receipt shows completion state without paper, keys, feedback or scores.

## All five controls

| Type | Student input | Preservation/validation |
| --- | --- | --- |
| Multiple choice | Radio or checkboxes according to pinned selection rule | IDs from the delivered attempt choices; canonical sorted set |
| True/false | Explicit true or false, or cleared/unanswered | Boolean false is a real answer, never treated as blank |
| Matching | Right-side choice for each displayed left item | Partial pairs allowed; configured right-item reuse is respected |
| Short answer | Text input area | Up to 100,000 characters; exact whitespace preserved; empty value is null |
| Essay | Larger text area | Same text limit and whitespace rules; no HTML interpretation |

Question IDs/options/matching IDs belong to the safe attempt DTO. Student screens never request the staff bank or use its version models. Labels, fieldsets, focusable controls and status messages are provided, with responsive single-column behavior and contained staff tables. These patterns do not themselves constitute WCAG certification.

## Recovery and conflict behavior

- Offline: the page retains the existing unsent draft in memory and pauses editing/saving. Reconnection permits an explicit save/status recovery. Nothing is written to localStorage, sessionStorage or IndexedDB. Reload/closing the tab can lose unacknowledged work; only acknowledged server saves are guaranteed to survive reload.
- Network errors/5xx after a save: outcome is uncertain. Retain and retry the exact pending request before sending newer edits. This permits the existing replay contract to acknowledge a save that committed before its response was lost.
- 409 concurrent edit: stop automatic writes, read current server answers, show each conflict, and require Use server or Keep local. Keep local rebases only after the explicit choice. Resume saving is a separate action. Other tabs can create another conflict; no tab silently overwrites another.
- 422 validation: show the failure; a known-rejected batch can be corrected. A malformed acknowledgement never advances local revisions.
- 429: respect numeric Retry-After with a monotonic retry barrier. Do not loop rapid retries.
- 419: offer explicit CSRF-cookie refresh and then retry the identical pending save. Authentication/session cookies continue through Axios; no bearer token is introduced.
- 401/403: clear private paper/draft state and take the mandatory login/forbidden path. The ordinary unsaved-leave warning cannot block this security redirect. Disposed pages ignore late asynchronous results.

Avoid editing the same attempt in multiple tabs. Leave warnings reduce accidental loss but browser termination and device failure remain possible. There is no promise of offline examination-taking or durable unsent-draft recovery.

## Timer and closure

The browser derives remaining time from server_now/deadline and monotonic performance.now(), conservatively subtracting the observed request round trip. Changing the workstation wall clock cannot extend the display. Status refresh runs every 30 seconds and on visibility/reconnect. At displayed zero the paper hides and editing stops; status is polled every 15 seconds for the authoritative terminal receipt. The browser never manufactures a submitted state.

The server rejects late answers and expires attempts at request boundaries; the existing scheduler performs disconnected expiry. Keep the Batch 4 scheduler running. A delayed scheduler may leave a stored in_progress row until the next authoritative expiry pass; monitoring records explicitly distinguish recorded state from an elapsed deadline. Unsaved text is not attached to a late submit. No grace period, extra time, retake allowance restoration or institution-specific policy is invented.

## Staff journey

1. A user with attempts.view opens Attempt monitoring and selects a scoped examination. This does not require examination authoring/view grants and does not disclose paper or instructions.
2. Participation lists span recorded revisions and support pagination, deadlines, terminal states and optional 30-second visible-tab refresh. Student identity appears only when the same user’s separate students.view scope includes that student; otherwise the UI shows a restricted identity. Emails and answer text are absent.
3. Open an attempt receipt. A current in-progress, unexpired, ungraded attempt may expose Void attempt only when the exact attempts.void scope covers its examination. Supply a reason (maximum 3,000 characters) and confirm. The server rechecks scope, expiry, state and grades inside its transaction; the UI flag is a hint, never authorization.
4. If expiry wins the race, the response can be accepted=false with deadline_elapsed and an auto-submitted receipt. A successful void records an audit event; it does not refund attempt allowance. Submitted/graded/result corrections remain separate backend workflows and future screens.

## Integration and performance

Attempt receipts are constructed in bulk: revisions, examinations, question counts and response counts use four grouped queries independent of page size. Schedules aggregate counts and live IDs instead of issuing per-row attempt queries. Pagination remains bounded by the existing API input rules. The public student receipt allowlist is unchanged; staff-only identity/action hints never enter student receipts.

Primary contracts: Laravel Sanctum SPA authentication https://github.com/laravel/docs/blob/13.x/sanctum.md and Vue security https://vuejs.org/guide/best-practices/security . Existing backend validation, transaction locks, audit boundaries and original FR statements remain authoritative. See BATCH10_API_ACCESS.md and BATCH10_VERIFICATION.md.
