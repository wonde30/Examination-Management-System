# Batch 3 API and implementation sequence

All paths below are under **/api/v1**. Use the Batch 2 cookie session, configured frontend Origin/Referer and X-XSRF-TOKEN for writes. First GET /sanctum/csrf-cookie, then POST /api/v1/auth/login with email/password and cookies. Axios needs withCredentials and withXSRFToken. No bearer tokens or public signup are added. The response envelope, request IDs and pagination continue unchanged.

Lists use page (1–100000), per_page (1–100, default 20). Question/category lists support course_id; question list also supports status. Examination list supports course_id. Other list filters are not implemented. Unknown query keys are rejected. Use returned IDs; never hardcode actor/type/course IDs.

## Route inventory

| Method | Path | Purpose |
| --- | --- | --- |
| GET | /question-types | Exact five proposal types, read only |
| GET, POST | /question-categories | Scoped list/create |
| PATCH | /question-categories/{id} | Rename/reparent within the same course |
| GET, POST | /questions | Scoped identity list/create version 1 |
| GET | /questions/{id} | Identity and version IDs |
| POST | /questions/{id}/versions | Append immutable content version |
| GET | /questions/{id}/versions/{version} | Public authoring DTO without keys |
| GET | /questions/{id}/versions/{version}/keys | Restricted DTO including keys |
| POST | /questions/{id}/archive | Archive without removing history |
| GET, POST | /examinations | Scoped identities/create draft revision 1 |
| GET | /examinations/{id} | Identity and revision summaries |
| GET, PUT | /examinations/{id}/eligibilities | Scoped list/one enrollment decision |
| GET, PATCH | /examination-revisions/{id} | Revision metadata/draft settings |
| GET, PUT | /examination-revisions/{id}/paper | Restricted exact content/replace draft composition |
| GET | /examination-revisions/{id}/reviews | Restricted paginated review history |
| POST | /examination-revisions/{id}/clone | Create the next draft revision |
| POST | /examination-revisions/{id}/submit | Draft to in_review |
| POST | /examination-revisions/{id}/review | Append independent decision |
| POST | /examination-revisions/{id}/schedule | Approved paper to scheduled |
| POST | /examination-revisions/{id}/publish | Approved paper to published |
| POST | /examination-revisions/{id}/unpublish | Released paper to unpublished |
| POST | /examination-revisions/{id}/cancel | Close a revision without deleting it |
| GET, POST | /examination-types | Configured types list/create |
| PATCH | /examination-types/{id} | Rename/activate/deactivate; code immutable |
| GET, POST | /grading-scales | List/create next immutable scale version |
| GET | /grading-scales/{id} | Exact scale and bands |
| GET, PUT | /examination-rules | Read/replace typed operational rules |

36 new routes. Existing Batch 1/2 routes remain. No arbitrary table-storage endpoint, deletion of exam history, key-edit endpoint, type-edit endpoint for the five fixed question types, or generic system-setting endpoint is exposed.

## 1. Configure reference values

Global exam_configuration.manage is required. University staff supply real values, for example using their own code/name:

```json
{"code":"YOUR_APPROVED_TYPE_CODE","name":"Your approved examination type","is_active":true}
```

POST examination-types returns its ID. PATCH requires name; is_active is optional; code cannot be changed. No production types are seeded.

Optional PUT examination-rules:

```json
{"max_duration_seconds":7200,"max_attempt_limit":2}
```

These are example settings, not approved Wollo rules. API safety caps are 1–86400 seconds and 1–100 attempts. If no rule row exists, these API caps apply. Configured rules are checked on create, draft update, submission and release; they do not rewrite historical revisions. Tightening rules may require a new reviewed revision before release.

POST grading-scales with institution-approved bands. This illustrative scale is synthetic:

```json
{"code":"SYNTHETIC-DEMO","name":"Example only","bands":[{"label":"Lower","lower_percent":"0.0000","upper_percent":"50.0000"},{"label":"Upper","lower_percent":"50.0000","upper_percent":"100.0000"}]}
```

Each POST for the same code creates version_no=max+1. Bands must be listed in ascending order, uniquely labeled, positive-width, contiguous and cover 0 through 100 with four-decimal precision. For future grade calculation use [lower, upper), with 100 included in the final band. No edit/delete endpoint can mutate a scale pinned by a paper. This batch configures scales; it does not calculate grades.

## 2. Create course categories and questions

POST question-categories:

```json
{"course_id":101,"name":"Approved course topic","parent_id":null}
```

101 is an example placeholder: use your real returned ID. Categories are unique by course/name. Parent must have the same course; cycles are rejected. PATCH requires name and accepts nullable parent_id. Course is immutable.

All question creation payloads use question_category_id, type, prompt and optional explanation. Treat prompt/option text as plain text in the frontend; never render untrusted raw HTML. Limits: prompt/explanation 30000 characters; option/item bodies 10000 characters. No file upload or rich-media HTML sanitizer is bundled.

MCQ, single correct answer:

```json
{"question_category_id":201,"type":"mcq","prompt":"Synthetic question","explanation":"Restricted rationale","allow_multiple":false,"options":[{"body":"First option","is_correct":true},{"body":"Second option","is_correct":false}]}
```

2–20 ordered options. With allow_multiple=false exactly one key is required; true requires at least one. Grading setting is exact_set, never partial credit invented by the API. POST returns question_id, version_id and version_no.

True/false:

```json
{"question_category_id":201,"type":"true_false","prompt":"Synthetic statement","correct_answer":false}
```

Matching:

```json
{"question_category_id":201,"type":"matching","prompt":"Match each item","left":["Left one","Left two"],"right":["Right one","Right two"],"pairs":[{"left":1,"right":2},{"left":2,"right":1}],"allow_right_reuse":false,"grading_method":"manual"}
```

2–50 items per side. Pair positions are **one-based input positions**, not database IDs. Every left item requires exactly one valid right item; repeated right use needs allow_right_reuse=true. grading_method is manual (default), exact_pairs or per_pair. Their execution belongs to the grading batch. DTO key reads return stored item IDs.

Short answer and essay:

```json
{"question_category_id":201,"type":"short_answer","prompt":"Explain the concept","explanation":"Restricted marking guidance"}
```

Use type=essay for essays. These have no objective key. Manual grading remains later work. Incompatible fields and unknown/nested fields are rejected.

To edit, POST questions/{id}/versions with a COMPLETE new content payload, **omit question_category_id** and add expected_version_no from current history. Old versions are never updated. A stale expected number returns 409. To archive, POST questions/{id}/archive with an empty object; no unarchive/delete endpoint is introduced. Existing paper references continue to resolve.

## 3. Create a draft examination

POST examinations:

```json
{"course_offering_id":301,"code":"YOUR-UNIQUE-EXAM-CODE","title":"Approved examination title","instructions":"Approved student instructions","examination_type_id":401,"starts_at":"2026-11-02T07:00:00Z","ends_at":"2026-11-02T09:00:00Z","duration_seconds":3600,"attempt_limit":1,"question_order":"fixed","weight_percent":"30.0000","grading_scale_id":null,"rounding_places":2}
```

Use actual IDs/dates and approved settings. Times MUST be explicit UTC Y-m-dTH:i:sZ; convert Africa/Nairobi local time before submission. The example 07:00Z is 10:00 in Ethiopia. The positive window must cover the duration and fall inside the offering semester. Course, offering, section, program and examination type must be active. question_order is fixed/random. Weight must be >0 and <=100; rounding_places 0–4. Values are configured, not claimed as university policy.

The response contains examination_id and revision. Revision ID differs from stable examination ID. Neither course_offering_id, code, author nor revision number can be retargeted through PATCH.

## 4. Compose and edit the draft

PUT examination-revisions/{revision_id}/paper:

```json
{"expected_updated_at":"2026-10-27 10:00:00.123456","questions":[{"question_version_id":501,"max_mark":"10.0000"},{"question_version_id":502,"max_mark":"5.0000"}]}
```

Use the exact updated_at returned by the server, including microseconds. For a legacy Batch 1/2 row whose updated_at is null, send JSON null; the field must still be PRESENT. A changed token returns 409. Refresh and deliberately merge before retrying. Do not invent/convert this token to local time.

PUT replaces the entire draft composition atomically, 1–300 ordered items. Position is derived from list order. Each selected exact question version must belong to a distinct active logical question in the offering's course and the actor's readable bank scope. max_mark is >0, <=1000000 with up to four decimals. Archived questions cannot be newly selected; historical paper content remains intact. The total is computed from marks rather than redundantly stored.

PATCH examination-revisions/{revision_id} accepts expected_updated_at plus any editable create-settings fields. It preserves omitted fields and returns a new token. Reviewed/released revisions cannot be edited in place. No latest-question substitution occurs after paper composition.

## 5. Submit, independently review and release

Each command sends expected_updated_at. POST submit requires a nonempty draft, valid active settings and a window that has not ended. It moves the latest draft to in_review.

Another authorized reviewer POSTs review:

```json
{"expected_updated_at":"RETURNED-TIMESTAMP","decision":"approve","comments":"Review completed"}
```

approve makes approved; reject/request_changes make rejected. Rejection/change requests require comments. The creator and recorded editors of that revision are forbidden from reviewing it. No self-approval exception exists for administrators. Every decision is append-only.

POST schedule requires an independently approved, nonexpired revision and a future starts_at. POST publish supports approved/scheduled/unpublished nonexpired revisions with an approval record. Both recheck current operational rules/active context. A scheduled revision remains scheduled: there is no automatic scheduler transition in this batch. Future delivery must interpret scheduled/published state AND the UTC window and eligibility; published does not permit access before starts_at.

POST unpublish accepts scheduled/published; POST cancel closes a nonclosed latest revision. Both refuse changes when recorded attempts exist. Cancelling live attempts, voiding submissions and rescheduling around existing attempts require the later attempt-management workflow; this package deliberately does not rewrite their history.

For changes after review, first unpublish a released unused paper if needed. POST clone on the latest rejected/approved/unpublished revision creates the next draft, copies exact question-version bindings and supersedes the source revision. All existing reviews/content remain stored. No exam with any recorded attempts may be cloned here. Edit/review the new draft afresh. Never delete/recreate old paper rows to bypass these controls.

## 6. Decide eligibility

PUT examinations/{examination_id}/eligibilities:

```json
{"course_enrollment_id":601,"status":"eligible","reason":"Verified by authorized staff"}
```

Upserts one explicit decision. Enrollment must match the offering. Eligible needs an active user, active enrollment, active matching program admission and semester section membership, plus active offering/course/section/program. ineligible requires a reason. Existing attempts block rewriting that student's decision in this batch. GET provides paginated scoped decisions. There is no automatic mass-eligibility grant and no claim that eligibility alone permits starting an attempt.

## Errors and next implementation

401=session required/revoked, 403=capability/independence denied, 404=not found in authorized scope, 409=stale/conflicting state or duplicate relational data, 419=CSRF, 422=field/integrity validation, 429=rate limit. SQL, credentials and exception traces are never returned in the production API envelope.

Use role_assignments[].permission_codes and their scopes from auth/me for navigation; the backend remains authoritative. Handle 409 by reloading, 422 with field errors, and 419 with a deliberate session/CSRF refresh. Do not silently resubmit a paper after a conflict.

Next batch: student-facing schedules/access, eligibility rechecks, attempt allocation, frozen random order, server deadlines, response validation, autosave and submission. This package exposes NO start/answer/submit-attempt endpoint and does not implement a frontend countdown, automatic submission or grading execution.
