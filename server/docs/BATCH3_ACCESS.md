# Batch 3 capability and scope contract

Capability and scope must come from the SAME role assignment, continuing Batch 2. A global ICT assignment cannot enlarge a department-scoped review/key grant. API input never chooses a role, author, reviewer, status, table or model.

| Actor | Initial Batch 3 rights |
| --- | --- |
| System Administrator | All 12 Batch 3 capabilities, global; independent review still required |
| Examination Officer | Scoped exam metadata/paper, draft scheduling/configuration, review, release, eligibility read/write, configuration read |
| Department Head | Unit exam metadata/paper/review, question-bank/key reads, eligibility/configuration reads |
| Instructor | Assigned-course question-bank/key read and authoring; assigned-offering exam metadata/paper/draft preparation; eligibility read/write; configuration read |
| Student | No preparation, unreleased paper, answer-key or configuration capabilities |
| College/Academic Dean | Unit examination metadata and configuration read |
| ICT Support Officer | No Batch 3 rights by default |
| Auditor/Quality Assurance | Scoped examination metadata and eligibility/configuration read; paper/key reads require a separate explicit grant |

config/batch3_access.php is the authoritative machine-readable matrix. Administrators can change grants with the existing Batch 2 role APIs. Permissions remain dynamic. The seeder uses a one-time marker and never silently reinstates revoked grants on later deployments.

Question-bank scope follows the course-owning academic unit, or a recorded instructor assignment to an offering of that course. Team teachers can read/reuse the course bank. Assigned-only instructors may append/archive their own questions; a global or matching owning-unit manager may manage other authors' questions. Existing teaching assignments remain meaningful until removed; closing an offering does not erase its historical assignment. Category hierarchy is course-local. There is no personal/self scope for preparation content.

Exam scope follows the offering's section/program unit, or that exact offering's instructor assignment. Shared course ownership does not confer another department's paper access. A course's bank and an offering's paper have separate authorization boundaries. An examination officer may schedule/edit settings without bank access; paper composition additionally needs question_bank.view for each selected question. Grant that capability explicitly if the officer must also select bank questions.

- examinations.view: metadata and scoped revision details. Instructions/composition are hidden from readers lacking examinations.paper.
- examinations.paper: exact unreleased paper prompts/options and review comments in the authorized offering scope. This does not reveal answer keys.
- question_bank.view: prompts/options/version history in the authorized course-bank scope.
- question_bank.keys: dedicated key endpoint; MCQ keys, boolean keys, matching mappings and explanations.
- question_bank.manage: creation, append-only versions, own-question archival or unit/global administration.
- examinations.manage: create/edit draft settings, compose paper, submit, clone a previously reviewed revision.
- examinations.review: append an independent approve/reject/request_changes decision.
- examinations.release: schedule/publish/unpublish/cancel as allowed by the state machine.
- eligibility.view/manage: offering-scoped decisions; enrolled active students with matching active admission/membership can be eligible.
- exam_configuration.view/manage: global reference reads; writes require GLOBAL manage scope.

The original creator and any actor recorded as editing that revision's draft/settings/composition/clone cannot approve it. Another authorized reviewer is required, including for System Administrators. Imported older papers have only their available creator/history; the application does not invent past editor identities. The review records and earlier paper/question versions are preserved.

Audit events record IDs, version numbers, state changes and scoped unit links. New question prompts, options, mappings and explanations are not copied into audit payloads. Review comments are restricted to paper readers; authors/reviewers must avoid placing answer keys into free-form titles or administrative reasons. Existing general audit access is unchanged.
