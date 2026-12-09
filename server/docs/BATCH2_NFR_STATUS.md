# NFR support after Batch 2

The proposal has no separately approved measurable NFR register. This is an implementation/evidence matrix, not invented acceptance approval.

| Quality | Implemented support | Remaining evidence |
|---|---|---|
| Authentication/security | Cookie sessions, CSRF middleware, explicit origins, login limits, generic credential failures, active/session-generation checks | Production HTTPS/cookie/proxy review and security assessment |
| Authorization | Capability-bound global/unit/assigned/self scopes; real policies; protected DTOs; no bearer/PAT path | Examination/answer/result authorization in later batches |
| Integrity | Existing FK/unique/CHECK constraints, transactional academic invariants, historical retargeting guards | Exam/grade state-machine and race tests |
| Auditability | Atomic sanitized events and normalized historical unit links; protected read-only evidence | Exam lifecycle events as later actions are implemented |
| Maintainability | Same locked framework, added modules, regression tests, conflict-checking updater and docs | Run the supplied CI in the user's actual repository |
| Performance | Bounded list inputs/sorts, eager-loaded roster relations, request-only permission cache | No achieved p95/load-capacity target claimed; shared-campus login defaults require review |
| Reliability | Account/session revocation and safe error contracts | Autosave, deadline/submission races, background delivery and recovery testing |
| Compatibility | Executed native Linux PHP/MySQL checks recorded separately | Windows, optional Docker, real browser engine and production execution not automatically certified |
| Recoverability | Source backups during checked updates; pre-update DB backup instructions | Actual backup/restore service, verified restoration and measured RPO/RTO remain Batch 7 |

The earlier draft's 100-student/p95<=2s and 24h/4h recovery figures remain proposed targets, not verified outcomes. Cookie/CSRF HTTP client checks do not replace accessibility/browser usability tests or a penetration test.
