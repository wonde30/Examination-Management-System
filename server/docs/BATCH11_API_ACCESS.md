# Batch 11 API and authorization integration

Base /api/v1; existing envelopes, pagination (per_page 1–100), error semantics, no-store headers and Sanctum SPA cookie/CSRF flow remain unchanged. No capability, role, migration or dependency is added. Existing 157 API route entries become 160 through three additive discovery/context routes.

| New method/path | Exact required read capability | Data boundary |
| --- | --- | --- |
| GET /grading/attempts | grading.view | Closed authorized attempt metadata; no script/keys/feedback |
| GET /results/attempts | results.view | Closed authorized attempt metadata; no script/keys/feedback |
| GET /results/attempts/{id} | results.view | One authorized closed attempt and calculation context |

Only submitted/auto_submitted rows with submitted_at enter these new routes. Pagination rejects unsupported query fields. Each result includes the existing receipt metadata plus independently authorized student identity (or null), graded_question_count (or null without exact grading.view), latest_result and active_publication metadata (or null without exact results.view), publication_ambiguous and capabilities.view_script/view_results/calculate. A global grading/result read grant cannot widen a unit/assigned calculate, identity, key or marking grant. Student identity requires students.view against the student’s own unit; emails are excluded.

Existing GET /grading/attempts/{id} adds capabilities.automatic/manual/correct/view_results and per-question capabilities.keys. The existing closed-script contract, exact answers, pinned identifiers, latest grade and revision token remain. Correct keys/explanations are not embedded; an explicit GET /questions/{question_id}/versions/{question_version_id}/keys rechecks question_bank.keys against its own course scope.

Existing GET /result-versions/{id} adds examination_code, title, attempt_no, is_latest, review_independent and capabilities.view_script/calculate/submit/review/publish/revoke. Action hints account for that exact permission/scope, closed state, latest version, current inputs, independence and publication history. Revocation remains possible for an older active publication. A previously published/revoked version never receives a republish hint. These hints are advisory: existing transactional mutation rules still enforce every condition independently.

All existing manual/correction/calculation/transition request and mutation-response contracts are preserved. After a successful write the UI reads authoritative state; it does not depend on additive read-only hints appearing in mutation responses. Grade history/review history endpoints remain paginated and unchanged. The student results DTO remains unchanged and contains no staff hints or private fields.

## Request identity and concurrency

| Operation | Identity/token supplied by client | Required write capability |
| --- | --- | --- |
| Initial manual marking | attempt_question_id + expected_grade_revision; decimal-string score, optional feedback | grading.manual |
| Append correction | Same question/revision + score + mandatory reason | grading.override |
| Objective fill/retry | Empty object on the closed attempt | grading.auto |
| Calculate | expected_version_no, zero before any version | results.calculate |
| Submit draft | Captured expected_status | results.calculate |
| Independent review | Captured expected_status, decision, optional/required comments | results.review |
| Publish approved | Captured expected_status | results.publish |
| Revoke active | Captured expected_status + mandatory reason | results.revoke |

A bank question ID is not an attempt_question_id. A result-version ID is not the stable results.id used by /student/results/{id}. No raw score/percentage/grader/grade-input list comes from the browser. Both normalization and exact decimal mathematics remain on the server.

Role and direct permissions contribute only their own supported global/unit/assigned/self scopes. UI pages require their read capability in addition to a particular write action; write grants do not implicitly grant private reading. Result-only department/dean/auditor actors must not acquire answer scripts because they can inspect totals. Students need student_results.view SELF and eligible ownership; another student/hidden/revoked result returns no data. Default ICT privileges grant no examination script/results authority.

401 clears session/private state; 403 clears protected action drafts and asks for access verification; 404 hides unavailable ownership/scope/publication; 409 pauses stale/uncertain editors until deliberate reload; 422 shows validation; 419/429 retain shared session/rate-limit guidance without automated workflow replay. No frontend permission flag can authorize an API write.

## Performance and integrity

New queue construction batches receipts, grade coverage, latest result/publication metadata and independently scoped identities/action checks for the bounded page. ResultMath now reads latest grade revision numbers in one grouped query instead of one query per selected grade. Exact input coverage/relationship validation, BCMath, rounding, band selection and published pinning are unchanged; regression tests cover their behavior.

No totals are denormalized into result_versions; exact grade references remain in result_version_grades. All 72 migration files and four Composer/npm manifests/locks are byte-identical to Batch 10. See BATCH11_VERIFICATION.md for actual test/query evidence and BATCH5_API.md for retained endpoint payloads and workflow rules.
