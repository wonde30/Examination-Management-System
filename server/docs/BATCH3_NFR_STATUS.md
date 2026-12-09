# Batch 3 nonfunctional status

This extends the existing NFR baseline; it does not invent an approved measurable NFR register.

| Area | Implemented support | Remaining verification |
| --- | --- | --- |
| Security | Cookie/CSRF foundation, capability+scope binding, separate key/paper reads, immutable reviewed content, independent decisions, safe DTO/errors | Deployment review, threat testing and future student/response/result controls |
| Integrity | Transactional writes/audit, scoped foreign-key consistency, optimistic draft/version checks, exact decimal inputs and pinned versions | Direct external SQL/imports must use equivalent checks; no universal database trigger enforcement claimed |
| Maintainability | Same framework/lockfile/migrations, explicit services/controllers, tests and checked update manifest | Team review and real deployment operations |
| Performance | Bounded pages, capped option/item/paper sizes; low-volume administration serialized through the existing control-plane lock | No concurrent-user/load/SLA target certified; do not use this lock for future autosaves |
| Reliability | History/attempt mutation guards and populated-upgrade preservation checks | Backup/restore drill, failover, deadline workers and real attempt recovery remain later work |
| Usability/accessibility | API validation and conflict contract documented | No Vue UI, keyboard, screen-reader, mobile or countdown interface shipped/tested |
| Localization/time | Explicit UTC input/storage, documented Nairobi conversion | Actual UI language/calendar requirements and user testing remain unverified |

No production deployment, real university data collection, approved grading thresholds, measured latency claim or backup success is represented by these tests.
