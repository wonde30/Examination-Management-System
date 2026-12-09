# Batch 5 grading and result API

Base: **/api/v1**, same cookie/CSRF/session flow as Batches 2–4. No new token, signup or authentication service is introduced. Use the same credentialed Axios client, configured Origin/Referer and X-XSRF-TOKEN for writes. Response envelopes, no-store headers, request IDs and list bounds remain unchanged.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | /grading/attempts/{id} | Closed answer script and latest marking state |
| POST | /grading/attempts/{id}/automatic | Fill missing supported objective grades |
| POST | /grading/attempts/{id}/manual | Initial grade for a manual question |
| POST | /grading/attempts/{id}/corrections | Reasoned append-only correction |
| GET | /grading/attempts/{id}/questions/{question}/history | Paginated grade revision history |
| GET | /grading/attempts/{id}/result-versions | Paginated calculated version history |
| POST | /grading/attempts/{id}/result-versions | Calculate/pin current exact grade inputs |
| GET | /result-versions/{id} | Authorized staff totals/status/publication metadata |
| GET | /result-versions/{id}/reviews | Paginated review history |
| POST | /result-versions/{id}/submit | Draft to in_review |
| POST | /result-versions/{id}/review | Independent approval/rejection/change request |
| POST | /result-versions/{id}/publish | Approved version to active publication |
| POST | /result-versions/{id}/revoke | Revoke an active publication with a reason |
| GET | /student/results | Own active published result list |
| GET | /student/results/{id} | Own currently published result by stable result ID |

15 new routes. All 125 previous entries remain. List query fields: page=1–100000, per_page=1–100 (default 20). Unknown query/payload fields are rejected. Student result IDs are stable results.id values, not result_versions.id or attempt IDs.

## 1. Close an attempt and run objective grading

Existing Batch 4 submit and expiry commands now invoke the engine in the SAME transaction before committing closure. Correct keys come from the exact question version pinned by examination_questions/attempt_questions. No latest bank version is substituted.

| Question type/configuration | Automatic rule |
| --- | --- |
| MCQ, single/multiple choice | Exact selected set equals correct set: full max_mark; otherwise zero |
| True/false | Explicit saved boolean equals key: full mark; null/unanswered is zero, including when key=false |
| Matching exact_pairs | Every configured pair exactly correct: full mark; otherwise zero |
| Matching per_pair | max_mark × correct pairs / configured left-item count, rounded half-up to four decimals |
| Matching manual | Pending manual grade |
| Short-answer and essay | Pending manual grade; no AI/text-similarity grading |

There is no invented negative marking or MCQ partial credit. Malformed legacy keys/cross-question response graphs are refused rather than guessed. Existing grades are preserved. For a legacy closed attempt, POST automatic with an empty object; it returns attempt_id, created_grades, existing_grades_preserved and manual_questions. Repeated calls do not append duplicate grades. manual_questions counts configured manual question types, including already marked ones; inspect latest_grade to identify pending work.

A grade needs responses.id even for an unanswered question. Where a closed question has no response aggregate, grading creates an EMPTY aggregate with save_revision=1 and saved_at=materialization time, audits it, and writes no fake typed answer. It does not claim the student saved that row. Existing response rows/save revisions/answers are unchanged. Consequently the retained Batch 4 saved_response_count field counts response aggregates, including these empty grading baselines; it must not be labeled an answered-question count in the UI.

## 2. Inspect scripts and mark manual questions

GET /grading/attempts/{attempt_id}. Only submitted/auto_submitted attempts qualify. Voided/live attempts cannot be marked/calculated/published. The staff script has exact saved student content, attempt-question IDs, response_id (possibly null), latest_grade, expected_grade_revision and grading_mode. Bank/question-version IDs are included for separately authorized key lookups, without embedding the keys.

POST manual:

```json
{"attempt_question_id":701,"expected_grade_revision":0,"score":"7.5000","feedback":"Authorized marking feedback"}
```

Use the displayed IDs. Initial manual marking applies only to short-answer/essay/manual matching. score is nonnegative, up to four decimal places and <= this pinned paper-question max_mark. Missing/cleared subjective answers remain for deliberate human assessment; the API does not invent an institution's manual marking policy. All direct grading remains scope-authorized and auditable.

POST corrections:

```json
{"attempt_question_id":701,"expected_grade_revision":1,"score":"8.0000","feedback":"Updated marking feedback","reason":"Verified correction after review"}
```

This needs grading.override, an existing grade and the exact latest revision. It may correct a manual or objective score. It appends a revision with method=manual, current actor and time. Existing grades/feedback are never edited. A stale expected revision returns 409. Initial manual endpoint refuses to replace an existing grade; correction without reason is invalid. An automatic retry never replaces this correction.

Grade history GET uses the displayed **attempt_question_id**, not a bank question ID. Score/feedback histories are private to scoped grading.view. No grade deletion, arbitrary grader/method assignment, automatic score override or direct result-input list is accepted.

## 3. Calculate an exact result version

POST /grading/attempts/{attempt_id}/result-versions:

```json
{"expected_version_no":0}
```

Use zero before any result version, otherwise the latest version_no from the staff list. Every question in the exact frozen paper must have ONE latest grade within 0..max_mark. Missing manual grades, mismatched/incomplete paper snapshots or invalid grade relationships block calculation. The backend selects/pins grade revision IDs itself; the client cannot submit a total or a grade_revision_ids array.

An unchanged latest draft returns that same draft when the supplied current version precondition matches. A stale version number returns 409. Changed grades or a deliberate new calculation after review/rejection/revocation create the next draft. Previous unpublished workflow versions become superseded. A previously published version remains visible while the correction is pending; a draft never replaces a student's result automatically.

result_versions stores workflow identity/time and result_version_grades stores exact references. No raw_score, total_possible, percentage, weighted_score or grading-band column is introduced. Returned values are derived:

- raw_score = sum of the selected grade-revision scores.
- total_possible = sum of the exact pinned paper-question maximum marks.
- percentage = raw_score / total_possible × 100.
- weighted_score = raw_score / total_possible × examination weight_percent, in percentage points (e.g. 45/50 at 30% weight gives 27).

BCMath handles decimal arithmetic. Stored grade precision is four decimals; percentage and weighted_score display use the pinned revision's rounding_places with half-up rounding. raw_score/total_possible remain four-decimal exact sums. percentage_unrounded exposes a 20-decimal calculation for inspection. A configured grade label is selected from the EXACT ratio using cross-multiplication, not the rounded display percentage; [lower,upper), with 100 included in the final band. Near a boundary the displayed rounded percentage may differ from the threshold comparison, which is intentional and documented.

Only the exact grading_scale_id already pinned by that examination revision is used. No scale means grade_label=null, not an invented passing threshold. Scales must be contiguous and cover 0–100. Published totals remain tied to their original grade references if a later correction is appended. Staff source_grades_current reports whether those references are still latest; it does not mutate them.

Each attempt has its own result. There is no invented best/latest/average-retake or course-wide aggregation policy. Course summary reporting remains later work.

## 4. Submit, independently review and publish

Each transition supplies the current workflow status, for example:

```json
{"expected_status":"draft"}
```

POST submit changes a latest draft to in_review. Its grade references must still be current.

Another authorized, scoped user POSTs review:

```json
{"expected_status":"in_review","decision":"approve","comments":"Verification complete"}
```

approve sets approved. reject/request_changes set rejected; both need comments. The calculator and all selected manual graders/correctors are forbidden from reviewing their own version, including administrators. Review rows are append-only. Rejected results need a new calculated draft/version; old decisions are preserved. Results with new grade revisions cannot progress using stale approval/input data.

POST publish:

```json
{"expected_status":"approved"}
```

Needs results.publish, a valid independent approval and current exact grades. It publishes the latest approved version. If another version of the SAME stable result is active, the transaction revokes that publication, marks its version superseded and activates the new one atomically. It does not delete old reviews, inputs or publication rows. Concurrent publication/calculation/grade changes serialize on the attempt. A failed audit rolls back the entire replacement, retaining the old visible publication.

Student access always selects an ACTIVE publication, not simply max(version_no). A pending correction cannot expose a draft or hide a still-active old snapshot. Multiple inconsistent legacy active publications are refused for review rather than arbitrarily selected.

## 5. Revoke or replace published results

POST revoke:

```json
{"expected_status":"published","reason":"Authorized publication review"}
```

It records revoked_by/time/reason on the publication and returns that version to approved. Student access stops immediately on later requests, with no fallback to an older revoked version. Publication history has one row per result version: an already published/revoked version cannot be republished. Calculate a NEW version, obtain fresh independent review and publish it. Revocation may target the active older publication while a newer draft is pending; it does not need to be the latest calculated version.

Appending a grade correction alone does NOT revoke a published result. Authorized staff must decide whether to revoke immediately or leave the old snapshot visible until an approved replacement is ready. No silent mark change or automatic publication is introduced.

## 6. Student result access

GET /student/results returns own active published results. GET /student/results/{stable_result_id} returns the currently active version. Hidden, revoked, another student's or nonexistent results return 404; lacking the self capability returns 403.

The DTO contains stable result ID, version_no, exam code/title, attempt_no, derived scores/percentage/weight/rounding/label and published_at. It excludes answers, prompts, keys, feedback, grade inputs, reviewer comments and staff identities. Existing no-store headers/session protection apply. Historical completed course enrollment does not transfer ownership or hide a still-published earned result; active account/self permission and eligible ownership remain required.

## Errors and integration

401=session/account revoked; 403=capability/scope or independent-review denial; 404=outside authorized ownership/scope; 409=live/voided/stale/invalid workflow or result graph; 419=CSRF; 422=payload, mark bound, missing grade or reason validation; 429=rate limit. Error envelopes hide SQL, credentials and stack traces.

Use strings for decimal marks. On 409 reload and reconcile explicitly; do not auto-increment revision numbers and blindly retry. On 422 show field errors. Grade and result editors must never render untrusted raw HTML from answers, feedback or comments. The frontend screens, consolidated reports, notifications, dashboards and exports are not supplied in this backend batch.
