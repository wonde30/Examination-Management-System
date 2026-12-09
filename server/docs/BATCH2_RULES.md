# Academic and audit integrity rules

The original normalized fact model remains. No duplicated user name/department is inserted into student profiles, and no raw result totals are reintroduced. The only new user attribute is a security session generation. New audit_log_units is an M:N historical authorization relation with unique(log,unit), explicit FKs and no repeated/comma-separated IDs.

Academic writes use validated resource-specific attributes, Laravel policies, scope-aware queries and a shared transaction coordinator. There is no request-controlled table name, arbitrary model CRUD, raw sort column or unrestricted fill(request()->all()).

Implemented rules:

- Colleges have no parent; departments require a different parent college. A used hierarchy cannot be retargeted through its type/parent fields.
- Programs/courses refer to scoped active units. Used ownership links are immutable; shared curriculum references do not grant edit rights to the owning course.
- Semester dates must be ordered and lie within their year. A year edit cannot strand its semesters outside the new bounds.
- Sections belong to programs; used program/cohort identity cannot change.
- Course offerings require a program-course association for the section's program. A used offering cannot change course, section or semester.
- Student program admission, semester section membership and course enrollment are separate facts. Section membership requires an active matching admission/program. Enrollment requires the matching active admission and section membership for that offering's semester.
- New links require active accounts/academic parents and open offerings as applicable. Existing enrollment may be withdrawn under a closed offering, preserving history. Some corrections under inactive parents require deliberate reactivation/review; no unapproved transfer/reorganization workflow is invented.
- Profile user identity and enrollment/admission/assignment identities cannot be repointed to a different person or course. Close/withdraw and create the appropriate new record rather than rewriting historical ownership.
- New instructor assignments require an active instructor and authorized offering; unit managers cannot reference an instructor outside their permitted context. Global managers can establish initial/cross-unit assignments.
- Referenced core facts are retained through active/closed/withdrawn/completed states. Physical removal is limited to unused reference/association cases or current teacher unassignment, with audit evidence retained.

Audit writes share the business transaction. The affected record's academic units/ancestors are captured relationally before an allowed deletion, so authorized unit auditors can still review the deletion. Global account/access events have no fabricated academic owner. No speculative backfill is made for pre-Batch 2 events. Audit API routes are read-only; application/DB-operator controls still matter because a SQL administrator can bypass application policies.

Unknown body fields are rejected. Expected duplicate/reference/CHECK conflicts return safe errors rather than SQL detail. Later exam/grade services must add their own type/version/state/completeness/concurrency rules; a foreign key alone does not establish those rules.
