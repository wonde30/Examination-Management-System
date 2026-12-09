# Batch 4 nonfunctional checkpoint

| Area | Implemented support | Unverified/remaining |
| --- | --- | --- |
| Security | Cookie/CSRF foundation; self-only student routes; safe DTOs/no keys; scoped monitoring; no-store API headers; current permission/session checks | Real deployment review, penetration assessment and future result module |
| Integrity | Normalized typed answers; exact snapshot links; per-response optimistic versions; transactional saves/audit; per-attempt serialization and cross-batch current-read guards | External direct SQL/imports need equivalent consistency checks |
| Reliability | Idempotent resumes/replays/submission/expiry; server deadlines; disconnected expiry command; grade-input protection | Client pending-save handling, offline persistence and real recovery drills |
| Concurrency | Concrete real MySQL multi-process start/save/administrative-snapshot checks | These are correctness scenarios, not a throughput/load/SLA certification |
| Performance | Bounded pages/save batches/papers; no global control-plane lock for student autosaves | Capacity, latency percentiles, storage growth and scheduler-backlog measurement |
| Usability/accessibility | API error/timing/conflict contract and frontend sequence documented | Actual Vue screens, periodic browser loop, keyboard/mobile/screen-reader validation |
| Deployment | Same dependency lock and 71 migrations; checked updater; scheduler instructions | No user's PC/server deployment, production cron or backup was performed |

No approved measurable NFR register or production capacity target was supplied. Functional counts and a few concurrent processes do not establish university-scale exam readiness. No evidence is invented for grading, notifications, reports, recovery or frontend behavior not yet implemented.
