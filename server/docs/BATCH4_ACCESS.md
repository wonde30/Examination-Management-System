# Batch 4 permissions and transaction boundaries

| Capability | Initial actor grants | Scope |
| --- | --- | --- |
| delivery.view | Student | Self: own released schedule metadata and attempt receipts |
| delivery.start | Student | Self: own explicitly eligible enrollment |
| delivery.respond | Student | Self: own live paper, typed response saves and submission |
| attempts.view | Administrator, Examination Officer, Department Head, Instructor, Dean, Auditor | Existing global/unit/assigned offering scope |
| attempts.void | Administrator, Examination Officer | Existing global/unit scope; reason required |

ICT Support receives no new rights. Administrators do not automatically receive student delivery rights. Student endpoints require a self-scoped assignment containing the requested capability AND the actor's student profile; a global grant cannot act as another student. Existing permission/scope binding remains on the SAME role assignment. Role permissions are editable through the existing access APIs; backend checks are authoritative.

The student can only access attempts linked through their own course enrollment. Question/option/matching IDs are checked against the exact attempt snapshot and question version. Student DTOs never call generic model serialization or expose explanations, correct keys, bank/version IDs, grading scales or review data. Plain-text answers preserve whitespace. Closed attempts provide receipts without questions or saved answers; published results access belongs to the result batch.

Admission, membership, enrollment and current offering/course/section/program state are rechecked for start/resume/live read/save/first submission. A release must be scheduled/published and the UTC window open. A historical schedule card is discovery metadata, not proof that a later start is authorized. Existing sessions still pass the active-account/auth_version middleware; writes reload the actor and current permission assignments inside their transaction.

Administrative attempt monitoring exposes participation receipts only, not answer scripts. In-progress attempts can be voided by a scoped authorized officer/admin with an audit reason; terminal attempts and inconsistent already-graded legacy attempts are refused. Voiding preserves all answers/order/history and consumes the configured attempt allowance. It never grants an extra retake or edits a grade/result.

## Concurrency protocol

Attempt saves/submissions use per-user and per-attempt row locks, not the global administrative role-row lock. Start uses the student's user row, the examination identity, eligibility and revision locks, allocating one attempt and its snapshot atomically. Current reads serialize repeated/concurrent starts. An active attempt resumes with the original deadline/order. New attempt allocation also needs the current expected_attempt_count, preventing an old retry from silently creating a retake after submission.

Batch 3 mutation paths now acquire the same examination identity lock, re-read the revision after it, and use locking current reads for attempt-existence guards. Under MySQL REPEATABLE READ a plain earlier snapshot could otherwise miss a committed new attempt. These changes are additive service corrections: old routes/contracts and migrations are preserved.

Autosaves lock the attempt and compare each response's save_revision. A batch validates all ownership/types/versions before writing. Any invalid/stale item rolls back the entire batch. An identical one-revision-old replay is acknowledged without a new save revision; a different stale answer receives 409. Submission/expiry/void and saves serialize on the attempt row. A final server-time checkpoint prevents acceptance if validation crosses the deadline.

Lifecycle and changed-save audit writes are in the same transaction as their operation. Answer text/options/pairs are never copied into audit metadata. If audit insertion fails, the corresponding state/answer write fails and rolls back. Expiry retries are safe. Existing saved-answer grade inputs are protected from mutation even if imported legacy data incorrectly labels their attempt in_progress.
