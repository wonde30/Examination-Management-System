# Relational normalization baseline

This is a fresh Batch 1 revision of the earlier conceptual schema. The target is 3NF for authoritative relational business facts. Normalization is established from dependencies and candidate keys, not from a table count or a claim that a migration command proves 3NF.

## Unnormalized example and anomalies

An illustrative wide examination record containing student name, student number, program name, course title, instructor names, paper settings, a list of options, selected answers, marks and reviewers mixes independent facts and repeated groups. Changing a course title in many attempts creates an update anomaly; requiring an attempt before a bank question can exist creates an insertion anomaly; deleting the last attempt must not delete the only course definition.

This is an illustrative anti-pattern, not a statement about Wollo University's actual current records.

## 1NF

Repeating groups are separate rows. Questions/options, paper composition, enrollment, matching pairs, MCQ selections, assignments and review decisions are relational child/association records. No core answer list is stored as comma-separated text or an `answer_payload` JSON blob. A text answer is a scalar text-domain value, not a list of related entity IDs.

Audit snapshots, non-relational configuration documents and framework payloads use JSON/serialized text as bounded operational document domains. They are not substitute storage for normalized questions, answer choices, enrollment, grades or reviews. Do not describe document metadata as a normalized university entity model.

## 2NF

Attributes depend on their whole candidate key, even when a surrogate ID is present. The database declares natural uniqueness explicitly:

| Relation | Candidate key | Dependent fact |
|---|---|---|
| course_offerings | course + section + semester | offering identity/state |
| course_enrollments | offering + student | enrollment state |
| instructor_assignments | offering + instructor | assignment |
| question_versions | question + version_no | content/type |
| examination_revisions | examination + revision_no | paper configuration/state |
| examination_attempts | eligibility + attempt_no | attempt timing/state |
| responses | attempt_question | current saved response revision |
| grade_revisions | response + revision_no | score/method/feedback |
| result_versions | result + version_no | calculation/review version metadata |

Course titles belong to courses, not enrollment rows. Role names belong to roles, not permission grants. Option text belongs to a question version's options, not to student selection rows.

## 3NF

Remove non-key/transitive copies of authoritative facts:

- User identity is stored once. Student/instructor profile keys are the corresponding user_id; they do not repeat name/email.
- Program admission, semester section membership, course registration and teaching assignment are different associations.
- Offering identifies course, section and semester. An examination stores offering_id rather than copying that tuple.
- Eligibility identifies examination plus course enrollment. An attempt identifies eligibility and a released paper revision, not a duplicate student_id/course_id.
- Attempt questions identify the attempt, exact paper question and display position. A response identifies an attempt question rather than duplicating the attempt and bank question.
- Question keys and selections use option/item identities; the referenced records supply type/version/text.
- A result identifies an attempt. A result version links exact grade revisions through result_version_grades. Student/course/examination identity derives through the attempt's associations.

The earlier draft stored raw_score, total_possible, weighted_score and grading_band_id on result_versions. **This Batch 1 removes all four fields.** They derive from selected grade revisions, exact paper marks, immutable examination weighting/rounding configuration and its immutable grading-scale version. No materialized total or duplicated final band is stored in the authoritative normalized schema.

Future calculation services will expose derived totals in read DTOs/API Resources. If a performance need later justifies a cache or materialized report, label it as a rebuildable projection and keep it outside the authoritative fact model; do not silently reintroduce it as an independent writable grade source.

## Historical integrity without duplicated totals

A grade correction appends grade_revision 2 instead of changing grade_revision 1. Result version 1 continues to reference revision 1; result version 2 may reference revision 2 after a new review. The paper/question/scale inputs referenced by those versions must also remain fixed once reviewed/used. This preserves what was reviewed without storing a second raw total as another source of truth.

The test suite verifies that a result's selected grade does not switch when a later grade revision is inserted. It does NOT claim that arbitrary SQL UPDATE is forbidden. Append-only version mutation rules, complete grade-set validation, approved state transitions, cross-table consistency and authorized correction services arrive in later batches.

## Database versus application invariants

Foreign keys prove referenced identities exist. They do not prove an eligible enrollment belongs to the same offering as the examination, a response option belongs to the correct question version, or every result input comes from the same attempt. Single-row CHECK constraints cannot perform those cross-table lookups. The later domain services must enforce them transactionally.

All declared FK update/delete actions are RESTRICT. Deactivate/archive referenced entities rather than cascading through examination history. Only authorized services may explicitly remove unused draft child rows after dependency checks.

## Version compatibility

This is a new-install baseline, not a conversion migration for a running older schema. Its normalized result model differs from the earlier documentation sketch. Use this package's migrations/models/dictionary together and update the earlier report diagrams to match after design review. No existing database has been converted or destroyed by this deliverable.

## Batch 2 amendment

users.auth_version is a security-state fact dependent on its user key, not a duplicated role/password attribute. audit_log_units relates an immutable audit event to its recorded unit context, with a natural unique pair and no non-key descriptive copies. It preserves scoped deletion evidence without placing repeated unit IDs into an answer/config JSON blob. No result total or academic identity duplication is added. All original 69 migration files remain unchanged; two additive migrations express the changes.


## Batch 3 amendment

No table, column or original migration changes. Authoring uses the original categories → questions → immutable question_versions and the separate choice/boolean/matching key relations. Matching pair input positions are resolved to real side-item foreign keys in one transaction, never JSON answer storage. Papers bind exact question_versions; marks remain on examination_questions, totals are calculated. Review decisions remain separate append-only facts. Scale versions and their bands are immutable through the API. Eligibility stores only the examination/enrollment relationship and decision, without copied course/student identities. UTC timestamps double as existing optimistic draft-update tokens; no redundant lock-version column was added. The administrative rule JSON contains nonrelational scalar limits only. Existing strict result normalization is unchanged.


## Batch 4 amendment

No table, column, model identity or migration changes. examination_attempts references one eligibility and exact examination_revision; attempt_questions persists the exact paper-question relation/order. responses holds the per-question save revision/time only. Typed answers use response_choices, response_booleans, response_texts and response_matches, with their own foreign keys; no serialized answer JSON or duplicated student/course fields is introduced. Student ownership is derived through eligibility/enrollment. Cleared responses retain their aggregate revision and remove type-child rows. Scores/results and their exact grade revision references remain unchanged. Deadline/time, total marks and receipt counts are derived or stored only at their proper lifecycle fact, without redundant aggregates.


## Batch 5 amendment

No schema, table, column or migration changes. A grade_revisions row belongs to one response and stores one immutable scoring decision. Corrections append, never update an older score/feedback. Empty closed questions receive an audited response identity only when needed for grading, with no fabricated typed answer. results identifies one attempt; result_versions stores version/workflow facts; result_version_grades selects exact grade revisions. Scores, totals, percentages, weighting and scale-band labels are derived on read and are not copied into result_versions. Publication/revocation and reviews remain separate relations; no mutable latest-grade substitution is made for historical results. Student/course ownership derives through existing normalized links, never duplicated identity columns. Core answers and grade inputs are not JSON storage.
