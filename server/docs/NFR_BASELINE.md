> Historical Batch 1 checkpoint. For current Batch 2 routes, access and updates, read BATCH2_API.md, BATCH2_ACCESS.md and the current schema dictionary.

# Non-functional requirements: candidate acceptance matrix

The supplied proposal contains the 38 FR statements and eight actors but no separate numbered, measurable NFR register. The documentation guideline asks for supplementary requirements; it does not establish university-specific load limits, RPO/RTO, response times or usability outcomes. The following are **proposed criteria**, not invented approved policies or passed results.

| ID | Quality goal | Batch 1 support and evidence | Remaining work |
|---|---|---|---|
| NFR-SEC-01 | Academic records require authenticated, authorized and scoped access | No academic HTTP routes exposed; guarded models; no automatic grants; safe error contracts | Actual login, policies, scope isolation and actor tests in Batch 2 onward |
| NFR-SEC-02 | Secrets/keys must not appear in student API data | Password/key fields hidden; error-leak regression tests; no bank endpoint | Separate author/student Resources and complete key-graph exclusion in Batches 3–5 |
| NFR-SEC-03 | Browser sessions use explicit origins and request verification | Sanctum stateful middleware/CORS configuration; CORS contract tests; encrypted session configuration | Actual login/CSRF/session-revocation tests in Batch 2; HTTPS/secure cookies at deployment |
| NFR-INT-01 | No orphan/duplicate core examination facts | Enforced MySQL FK, natural unique and CHECK constraints; integration tests | Cross-table consistency and allowed state transitions in domain actions |
| NFR-INT-02 | Approved/history inputs cannot silently change | Versioned question/paper/grade/result relationships; no redundant result totals; selected-grade linkage test | Append-only mutation controls, version-specific review/publication, concurrency tests |
| NFR-REL-01 | Acknowledged answers remain recoverable and terminal submission is consistent | Typed answer relations, save revision and deadline fields prepared | Autosave, idempotent submission, retries and disconnected expiry tests in Batch 4 |
| NFR-PERF-01 | Bounded API reads and efficient queries | per_page capped at 100; sorting allowlist; indexes; development lazy-loading guard | Real query/load profiling; no throughput or latency certification yet |
| NFR-PERF-02 | Agree an examination load/latency target | Earlier design draft proposed 100 concurrent students and p95 save <=2s | Stakeholder confirmation, realistic hardware/network and actual Batch 4–7 load evidence |
| NFR-REC-01 | Backups can restore required records/assets | Backup/restore metadata relations only | Real backup service, isolated restore and measured RPO/RTO in Batch 7; earlier 24h/4h draft targets remain unapproved |
| NFR-OBS-01 | Failures can be correlated safely | Server request IDs; route-template metadata; JSON daily logs; sanitized API errors | Production log permissions/redaction, alerting and retention review |
| NFR-MAINT-01 | Reproducible, understandable implementation | Composer lock; typed code; formatter; tests; explicit model map; docs | Continue module-level tests and FR tracking; run supplied CI on actual repository |
| NFR-COMP-01 | Supported runtime/database and browser clients | Native PHP/MySQL execution results recorded separately | Windows/Docker/GitHub execution not claimed; frontend browser compatibility later |
| NFR-TIME-01 | Consistent authoritative time | UTC app/database session, microsecond datetimes; display timezone is separate | Server-authoritative attempt timing, expiry race tests and confirmed late-start policy |
| NFR-USAB-01 | Clear failures and user task feedback | Stable field-error/status/request-ID contracts | Actual Vue UI, accessibility and representative-user task validation |

No row should be marked fully achieved solely because its table or configuration file exists. Keep verified evidence and remaining work separate in the graduation report.
