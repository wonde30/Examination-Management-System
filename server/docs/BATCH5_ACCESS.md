# Batch 5 capabilities and independent review

| Capability | Initial grants |
| --- | --- |
| grading.view | Administrator, Examination Officer, Instructor |
| grading.auto | Administrator, Examination Officer, Instructor |
| grading.manual | Administrator, Instructor |
| grading.override | Administrator, Instructor |
| results.view | Administrator, Examination Officer, Department Head, Instructor, Dean, Auditor |
| results.calculate | Administrator, Examination Officer, Instructor |
| results.review | Administrator, Examination Officer, Department Head, Instructor |
| results.publish, results.revoke | Administrator, Examination Officer |
| student_results.view | Student, self only |

ICT Support receives no new rights. These are explicit initial application defaults, not a claim of an officially ratified university authorization policy. config/batch5_access.php is the machine-readable catalog. Existing access APIs let authorized administrators review/change grants. Capability and scope always come from the SAME role assignment; an unrelated global role cannot enlarge an assigned/unit grading or result permission.

Staff scope follows the attempt's pinned examination revision and offering's section/program academic unit, or that exact offering's instructor assignment. Shared course ownership does not grant another unit's scripts/results. All grading/result writes reload the active actor/auth_version, recheck current permissions and lock the attempt. Student autosaves retain their existing per-attempt locks; no new global grading lock is introduced.

Scripts require grading.view and a submitted/auto_submitted attempt. They contain exact student answers, latest grade/feedback, marking mode and bank/version IDs needed to request keys separately. The five question types remain fixed. Correct keys/explanations are NOT automatically returned by a script read: the existing question_bank.keys endpoint enforces its own course scope. Department heads/deans/auditors receiving results.view do not thereby receive answer scripts.

Automatic grading is a trusted consequence of closing an eligible attempt; the submitting student is not granted grading.auto or any score/answer-key endpoint. Automatic grade rows have method=automatic and graded_by=null. Authorized staff/CLI backfill can retry missing objective grading. An existing grade, including a manual objective correction, is never overwritten by an automatic retry.

Manual initial grades apply to short-answer, essay and matching configured manual. Corrections require grading.override, an existing grade, the expected latest revision and a reason; they append another grade_revisions row. A score cannot exceed the exact paper-question maximum. Client-supplied grader/method/result-input identities are rejected.

Result approval is independent: the calculator AND every selected manual grader/corrector are excluded from reviewing that version. The check applies even to System Administrators. An automatic trigger's audit actor is not treated as a manual grader. Reviewers need scope on the same offering, and current pinned grades must still be latest. A different authorized instructor can review team grading where they contributed none of the selected manual grades. Publication requires a valid independent approval and fresh inputs.

Student result routes require self-scoped student_results.view and the actor's student profile. Ownership derives through the result's attempt, eligibility and course enrollment; only active publications for eligible, submitted/auto_submitted attempts are visible. Completed/withdrawn historical course enrollment does not transfer or erase ownership of an earned result. Account/session/permission revocation still applies. Students receive computed scores/label and publication metadata only, never scripts, feedback, keys, grade IDs, review comments or a pending correction's totals.

Audit events record lifecycle transitions, response/grade/version IDs, revision numbers and reasons, with academic unit links. They do not copy answer content, feedback, numeric marks or review comments into a more broadly readable audit payload. Free-form administrative reasons should not contain answer keys. A failed audit insert rolls back its grading/result/publication transaction.
