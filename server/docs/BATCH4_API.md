> Historical Batch 4 checkpoint. In the combined Batch 5 backend, closing an attempt also creates missing supported objective grades. See BATCH5_API.md for grading/results and the meaning of empty grading response aggregates. Students still cannot see unpublished scores.

# Batch 4 student delivery API

All routes use the existing **/api/v1** base and cookie/CSRF authentication. GET /sanctum/csrf-cookie, then POST /api/v1/auth/login. Use credentialed requests, the configured Origin/Referer and X-XSRF-TOKEN for writes. No bearer tokens or public signup are introduced. Existing response envelope, request IDs, no-store headers and pagination apply.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | /student/examinations | Own released eligible schedule metadata |
| GET | /student/attempts | Own paginated attempt receipts |
| POST | /student/examinations/{id}/attempts | Allocate or resume an attempt |
| GET | /student/attempts/{id} | Own live paper/answers or closed receipt |
| PUT | /student/attempts/{id}/answers | Atomically autosave 1–50 changed answers |
| POST | /student/attempts/{id}/submit | Submit the last saved state |
| GET | /examinations/{id}/attempts | Authorized staff participation metadata |
| GET | /attempts/{id} | Authorized staff attempt receipt |
| POST | /attempts/{id}/void | Authorized staff void of an in-progress attempt |

Nine new routes. No response/attempt deletion, client deadline override, grading, student answer-key access or arbitrary table route is added. List query fields are page=1–100000 and per_page=1–100 (default 20). Unsupported fields are rejected.

## 1. Discover the student's examinations

GET /student/examinations returns the latest scheduled/published revision for each of the student's active explicitly eligible course enrollments. Cards contain id, code, title, starts_at, ends_at, duration_seconds, attempt_limit, attempt_count, active_attempt_id, status and window_state=upcoming/open/closed. No instructions, prompts or keys are returned. Historical cards can remain visible after their window; they are not permission to start. Current academic membership/status and the window are rechecked on start.

A scheduled paper works at its start time without a scheduler changing its status to published. Both released states require starts_at <= server_now < ends_at. The frontend may show a schedule before opening, but cannot obtain its paper before a valid attempt starts.

## 2. Start or resume

POST /student/examinations/{examination_id}/attempts:

```json
{"expected_attempt_count":0}
```

Use attempt_count from the schedule. The response data contains accepted, resumed and attempt. Repeated/concurrent requests while the same attempt is active return that attempt with unchanged deadline/order. If an active attempt has just expired, the response closes it and returns accepted=false, reason=deadline_elapsed; it does not also allocate a retake. Refresh the count and obtain deliberate confirmation in the UI before starting another attempt.

Allocation requires the actor's own eligible enrollment, active admission and section membership, active academic context, released latest revision, a nonempty valid paper, an open UTC window and remaining configured attempt allowance. All existing attempt statuses, including voided, consume the allowance. Attempt numbers use the next historical number and never overwrite a previous attempt. A stale expected_attempt_count or exhausted limit returns 409.

The server sets started_at and deadline_at=min(started_at+duration_seconds, ends_at), after lock waits and validation. A late start receives only the remaining availability time. Client time, duration, student ID, author, status and deadline fields are rejected. Fixed question order follows the paper; random uses a cryptographically secure shuffle once and persists attempt_questions. Reloading never reshuffles or extends the deadline. Options and matching item lists retain their authored order; no option-randomization feature was invented.

## 3. Load the live paper

GET /student/attempts/{attempt_id}. An in-progress authorized attempt returns receipt fields, instructions and questions. Every question has attempt_question_id, position, type, prompt, max_mark, save_revision and answer. MCQ includes allow_multiple and options [{id,position,body}]; matching includes allow_right_reuse, left and right item lists. True/false and text types need no key/settings DTO.

A never-saved question has save_revision=0 and answer=null. Existing saved MCQ/matching clear answers read as []; boolean/text clear answers read as null. JSON false is a real saved answer, not missing data. Explicitly stored blank text is normalized to unanswered; nonempty whitespace and indentation are preserved.

Receipts contain id, examination_id/code, title, attempt_no, status, started_at, deadline_at, submitted_at, server_now, remaining_seconds, deadline_elapsed, question_count and saved_response_count. All times are explicit UTC ISO timestamps. deadline_elapsed signals a due in-progress record not yet persisted by an expiry pass, which is possible in metadata lists. Loading an individual student attempt enforces expiry before returning paper content. Closed receipts omit questions, answers and instructions. A receipt is not a score or result.

## 4. Autosave changed answers

PUT /student/attempts/{attempt_id}/answers:

```json
{"answers":[{"attempt_question_id":701,"expected_save_revision":0,"answer":[801]},{"attempt_question_id":702,"expected_save_revision":0,"answer":false},{"attempt_question_id":703,"expected_save_revision":0,"answer":"Exact student answer text"}]}
```

IDs above are placeholders; use displayed attempt-question and option IDs. expected_save_revision is the last acknowledged server revision for EACH question, not the attempt number. Each successful changed answer increments its response revision; unchanged answers do not increment it. The response contains accepted, attempt and saved acknowledgments with attempt_question_id, save_revision, saved_at and replayed.

| Type | answer shape | Constraints |
| --- | --- | --- |
| mcq | Array of option IDs, or null to clear | Exact displayed question; distinct IDs; at most 20; single-choice allows at most one |
| true_false | JSON true, false or null | String "false", numeric values and guessed key objects are rejected |
| matching | Array of {left_item_id,right_item_id}, or null | Displayed version's items; distinct left IDs; right reuse only if allowed; partial matches permitted; at most 50 pairs |
| short_answer, essay | String or null | At most 100000 characters; nonempty text/whitespace preserved; empty string/null clears |

Matching example:

```json
{"answers":[{"attempt_question_id":704,"expected_save_revision":0,"answer":[{"left_item_id":901,"right_item_id":1002}]}]}
```

The batch contains 1–50 DISTINCT attempt-question IDs. Unknown top-level/nested fields are rejected. Option/matching IDs cannot be taken from another question, version, attempt or student. Source question edits never retarget the pinned attempt content. Core answers stay in normalized response_choices/response_booleans/response_texts/response_matches, not JSON payload storage.

All items validate before any new answer is applied. A malformed item, foreign ID, stale revision or audit failure causes the whole batch to fail. An identical replay with expected revision exactly one behind the current revision is acknowledged without a new write/audit; other stale versions or conflicting text return 409. This lets a lost successful HTTP response be retried safely without adding an idempotency table. On 409 reload and deliberately reconcile; never automatically overwrite the server answer with a stale tab's state.

At the final locked server-time checkpoint, if now >= deadline, the operation commits auto_submitted and returns HTTP 200 with **accepted=false**, reason=deadline_elapsed, a closed receipt and saved=[]. No submitted late answer is written. Accepted saves use that checkpoint timestamp, even if commit/audit finishes slightly later. A transport 200 alone is NOT confirmation that answers were accepted: inspect accepted and saved acknowledgments.

## 5. Submit

POST /student/attempts/{attempt_id}/submit with an empty JSON object:

```json
{}
```

It submits **the last successfully saved state**, not unsent local edits. Flush and acknowledge the save queue first. The response data contains accepted, already_submitted (for manual submissions) and attempt. Repeat manual submissions return the same submitted receipt without another transition/audit. Submitted/voided attempts cannot receive saves. After expiry, submit returns accepted=false and the auto_submitted receipt; the server never treats an expired client timestamp as a timely submission.

A deadline exactly equal to now is closed. submitted_at for automatic closure is the effective deadline, not the later worker execution time. Missing questions are allowed and remain unanswered. No score, automatic grading or result publication is triggered in this batch.

## 6. Staff monitoring and void

GET /examinations/{id}/attempts and GET /attempts/{id} need attempts.view on that offering through the same global/unit/assigned role assignment. They expose receipts only; no raw answer scripts, correct keys or prompts. Student IDs are resolved internally through eligibility/enrollment rather than duplicated into attempt rows. Authorized academic APIs remain available for roster context.

POST /attempts/{id}/void:

```json
{"reason":"Authorized incident explanation"}
```

Needs attempts.void in the offering scope. It only closes an in-progress ungraded attempt as voided, retaining order, responses and history; reason is audited. Already expired attempts are auto_submitted and return accepted=false. Terminal/graded legacy states return 409. This does not restore an attempt allowance, delete a score, reschedule a paper or void published results.

## Errors and expiry

401=session/account revoked; 403=capability, self scope, current eligibility or academic-context denial; 404=not found in the authorized ownership/scope; 409=window, limit, stale/closed/conflicting state; 419=CSRF; 422=payload/answer validation; 429=rate limit. API error envelopes do not include SQL, credentials or stack traces.

The existing API rate limit defaults to 60 requests/minute per user. A serialized save queue at about 10-second intervals plus restrained resync requests fits this development default; this is an integration suggestion, not a certified performance target or approved NFR. Do not poll every question separately. Inspect Retry-After on 429.

Run the scheduler described in BATCH4_OPERATIONS.md. Request-time expiry cannot be bypassed by disconnecting, disabling JavaScript or changing the client clock. During a disconnection the backend can only preserve acknowledged saves; unsent local work cannot be recovered by the server. Student UI, grading/results, notifications and reports are later deliverables.
