# Batch 5 nonfunctional checkpoint

| Area | Implemented support | Remaining/unverified |
| --- | --- | --- |
| Integrity | Exact decimal scoring, normalized append-only grade revisions, pinned result inputs, one-paper coverage checks, mark bounds and workflow preconditions | External SQL/imports must preserve equivalent relationships |
| Security | Closed/scoped scripts, separate key grants, independent approval, self-only active student publications and no-store responses | Production threat/penetration review and actual deployment controls |
| Reliability | Atomic close+objective grading, safe retries/backfill, correction history, publication replacement/revocation with atomic audit | Backup/restore, disaster recovery and production failure operations |
| Concurrency | Concrete multi-process MySQL grade/calculate/stale-publisher correctness checks | No load, throughput or latency SLA certification |
| Maintainability | Same framework/lockfile and 71 migrations, explicit services/controllers, preserved earlier regression coverage and checked updater | Team review, UI integration and deployment automation |
| Usability/accessibility | Error, decimal and revision/state contracts documented | No Vue grading/results UI, keyboard/mobile/screen-reader testing |
| Scope completeness | Backend FR-22–27 grading/results workflows | Reports/exports, notifications, dashboards and recovery remain later work |

There is no separately approved measurable NFR register. Test counts and a few concurrent processes do not establish university-scale production readiness. No official university grade thresholds, retake aggregation rule, interviews, deployment results or recovery evidence is invented.
