# Batch 10 API and access contract

All paths below are relative to /api/v1. Existing envelope, errors, pagination and Sanctum session-cookie authentication remain unchanged. Student active-paper reads require current ownership and SELF capabilities. The original 107-capability catalog and dynamic role/direct-grant model are unchanged.

| Method/path | Capability and scope | Response/use |
| --- | --- | --- |
| GET /student/examinations | delivery.view SELF | Own eligible schedule metadata |
| GET /student/attempts | delivery.view SELF | Own paginated allowlisted receipts |
| POST /student/examinations/{id}/attempts | delivery.start + delivery.respond SELF | Explicit allocation/resume; existing expected_attempt_count contract |
| GET /student/attempts/{id} | delivery.view SELF; additional delivery.respond for live paper | Safe active paper or closed receipt |
| PUT /student/attempts/{id}/answers | delivery.respond SELF | Atomic typed answers with expected_save_revision; replay support |
| POST /student/attempts/{id}/submit | delivery.respond SELF | Empty body; idempotent final submission/expiry receipt |
| GET /attempt-examinations | attempts.view exact effective scope | NEW bounded metadata discovery, latest revision title/status/number |
| GET /examinations/{id}/attempts | attempts.view exact effective scope | Participation receipts across revisions |
| GET /attempts/{id} | attempts.view exact effective scope | Staff receipt with independently scoped identity/action hints |
| POST /attempts/{id}/void | attempts.void exact effective scope | Existing required reason and transactional state/grade checks |

The new discovery query selects only examination id/code/course_offering_id and latest revision metadata. It does not borrow examinations.view or return full paper/instructions. The complete API now has 157 route entries, one more than Batch 9.

Staff list/detail receipts add `student` (id, name, student_number or null) and `capabilities.void` (boolean). The former checks students.view against the student’s unit independently; the latter checks attempts.void against the examination’s unit/assignment plus current state, expiry and grade presence. A global attempts.view grant therefore cannot widen a narrower identity/void grant. Student receipts retain their original allowlist and do not include either staff field.

The server determines ownership, eligibility, deadlines, choice membership, text limits and optimistic revisions. Frontend route/menu/action checks provide usability only. Another student receives no attempt data. Default ICT access does not gain paper/attempt authority from a role name. A current hint may become stale before a write, so every void still revalidates its full conditions inside the transaction.

The student payload contains only delivered question content, its attempt-bound control IDs, current answer/save revision, marks and configured answer-control rules. It excludes answer keys, explanations, question-bank/version identifiers, grades, review comments and other students’ data. Terminal student responses contain no question paper. Accepted=false deadline responses must be handled as authoritative closure, not a successful late save.

See BATCH4_API.md and BATCH4_ACCESS.md for the original delivery request contracts; this batch preserves them. See BATCH10_WORKFLOWS.md for conflict, failure and secure-navigation behavior. No migration, permission catalog, Composer/npm manifest or lock change is required.
