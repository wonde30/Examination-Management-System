# University Concurrency Target Decision Pack

**Document ID**: PROMPT-28
**Date**: 2026-12-09
**Prepared for**: Registrar, Examination Office, ICT Directorate and other authorized university decision-makers
**System**: WU Examination Management System (Batch 12)
**Release gate addressed**: G-05 Performance and capacity
**External blocker addressed**: `CAPACITY` in `GO_LIVE_STATUS.json`

**Status of this document**: decision preparation only. It records no approval, recommends no number, changes no release status, and does not deploy or test anything.

---

## 1. Purpose and connection to gate G-05

Gate G-05 asks one question: can this system carry the university's real examination load, and who says so?

The university must answer that question before a capacity test can be designed. A test needs a number to aim at. Right now no approved number exists. The development team has only a proposed test figure. This document gives the university the information it needs to set the number, and gives the team a defined way to test against it afterwards.

What this document does:

- states the evidence that exists today, and its limits;
- defines the five different "user counts" that are often confused;
- lists the decisions only the university can make;
- provides a blank approval record;
- describes how the team will turn an approved target into a repeatable test.

What this document does not do:

- it does not approve a target;
- it does not declare G-05 passed;
- it does not change `GO_LIVE_STATUS.json`;
- it does not certify any capacity result.

**Current gate status: G-05 = PARTIAL. Current blocker status: `CAPACITY` = `NOT_EXECUTED_OR_NOT_APPROVED`.** Both stay as they are until the university approves a target and a test passes against it.

### 1.1 What G-05 requires today

From `docs/22-production-release-checklist.md` §2, gate G-05 requires:

> Query-count measurements, 50/100 read load results, 500-candidate staging plan executed, soak/disconnect/reconnect results.

From `GO_LIVE_STATUS.json`, the `CAPACITY` blocker requires:

> Approved simultaneous-user/mixed-workload/error/percentile/soak targets and measured production-equivalent results.

Read together, G-05 has two halves:

1. **An approved target.** A written, owned set of load, latency, reliability and duration expectations. This half is missing. It is the subject of this document.
2. **A measured result.** A test on production-equivalent hardware that meets that target. This half cannot start until half 1 exists.

No amount of engineering work can close half 1. Only the university can.

---

## 2. Current evidence and its limits

### 2.1 What has been measured

All of the following ran on a local workstation with a single MySQL instance, one examination, and synthetic academic data. None of it ran on a production host.

| Evidence | Result | Where recorded |
| --- | --- | --- |
| Backend test suite | 218 passed, 1,951 assertions, exit 0 | `20-comprehensive-end-to-end-audit.md` §21.6 |
| Frontend test suite | 144 passed, 30 files, exit 0 | same |
| Type-check, lint, production build | all exit 0 | same |
| Query counts, grading script (5 and 15 questions) | 60 queries, constant | §21.3 |
| Query counts, student published results (1 and 2 rows) | 11 queries, constant | §21.3 |
| Single-user latency, 9 endpoints, 15 requests each | P95 between 31.6 ms and 53.9 ms | §21.3 |
| 50 authenticated read requests | 50/50 HTTP 200, P95 1,563 ms | §21.4 |
| 100 authenticated read requests | 100/100 HTTP 200, P95 2,940 ms | §21.4 |
| 100 health checks | 100/100 HTTP 200 | §21.4 |
| Bounded write probe | 20 clients × 5 saves = 100 acknowledged saves, P95 1,029 ms, 0 errors | `batch12_evidence/load-probe.json` |

### 2.2 Limits that must not be overstated

These limits are factual, not a criticism of the work. Reviewers should read every capacity claim in this package with them in mind.

1. **The 50 and 100 "concurrent" read runs used 6 client processes.** The audit table records `Clients: 6` for both runs. They measure 50 and 100 requests from a small pool. They are not 50 or 100 simultaneous users, and they do not test session, cookie or CSRF behaviour at that scale.
2. **Latency rises steeply with load on the local machine.** Single-user P95 is about 32–54 ms. The 100-request run reaches 2,940 ms P95. This is a local workstation with one database; the shape of the curve is useful, the absolute numbers are not transferable.
3. **The write probe tested save correctness and acknowledgement, not examination behaviour.** It wrote answers on disposable synthetic accounts. It did not test simultaneous logins, timer enforcement under load, submission bursts, or reconnection.
4. **No soak test exists.** Nothing ran for an hour, let alone a full examination window.
5. **No submission or deadline burst was measured.** The single riskiest minute in a real examination — the moment many candidates submit — has never been exercised.
6. **No staff or administrative load was measured.** Monitoring, grading, report and export traffic during a live examination is untested.
7. **No production host exists.** No CPU, memory, database size, network path, TLS terminator or PHP-FPM worker count has been specified, so "production-equivalent" is currently undefined.
8. **Data volume is not representative.** One offering, two students, one paper. Index behaviour at real volume is unproven.
9. **No approved latency target exists.** `load-probe.json` records `approved_latency_target: null`.

### 2.3 Conclusion from the evidence

The system is efficient per request. That is proven at the query-count level and at single-user level. Scale is not proven, and cannot be proven until the university states what scale means for Wollo University.

The 50-request and 100-request runs must not be presented as proof of any larger target.

---

## 3. Why the university must approve the target

| Reason | Explanation |
| --- | --- |
| Only the university knows its cohort sizes | The team cannot see the student register, the examination calendar or the number of candidates in a compulsory course. |
| Capacity is a service promise | A published target becomes the standard the system is judged against, and the basis for any later complaint or dispute. |
| It sets the bill | Hosting size, database size and support staffing follow from the target. A target that is too high wastes money; too low risks a failed examination. |
| It decides the risk tolerance | Whether a slow last five minutes is acceptable is an academic decision, not a technical one. |
| It fixes the failure rules | The university must say what counts as a failed examination run: any HTTP 500, any lost saved answer, any candidate unable to submit. |
| It is required for acceptance | Gate G-05 cannot be signed by the development team. The responsible university owner must sign it. |
| It protects the audit trail | An approved number dated before the test prevents later disagreement about whether the test was fair. |

The development team can propose test parameters. It cannot approve them, and it has not.

---

## 4. Five different user counts

Most capacity misunderstandings come from using one word, "users", for five different things. The university decision must name each one separately.

| Term | Definition | Why it matters |
| --- | --- | --- |
| **A. Registered students** | Every active student record in the system. | Sizes the database and login directory. Does not size the servers. A university with 20,000 students may still have only 300 candidates in one examination. |
| **B. Candidates eligible for a particular examination** | Students with an active eligibility decision for one examination. | Sizes the roster, report and grading load. They do not all sit at once; eligibility is not concurrency. |
| **C. Candidates expected to start simultaneously** | Candidates who begin the same examination within the first few minutes. | This is the real login and start spike. It is often 60–90 % of B, but only the Examination Office knows the real attendance pattern. |
| **D. Peak concurrent active examination sessions** | The largest number of candidates holding an open attempt at the same moment. | **This is the figure gate G-05 needs.** It sizes PHP-FPM workers, database connections, autosave throughput and the network. |
| **E. Supporting staff and administrative users** | Invigilators, examination officers, instructors grading, deans viewing dashboards, ICT support. | Adds background load during the same window, plus report and export traffic. Usually a small count but with expensive queries. |

Useful relationship, stated in words rather than numbers:

> Peak concurrent sessions (D) is at most the number of candidates who start (C), and it stays near that number for as long as the examination window lasts. It falls only when candidates submit early.

So the university must supply three things per examination type: how many candidates are eligible, how many actually attend, and how long the window is.

### 4.1 Also needed: arrival pattern

Concurrency alone is not enough. Two universities with the same peak need different systems if one has candidates arriving over 30 minutes and the other has 300 candidates pressing "Start" in the same 60 seconds. The university should state which pattern is realistic:

- **Spread arrival**: candidates start over 15–30 minutes as they are seated.
- **Block arrival**: an invigilated cohort starts together on a signal.
- **Mixed**: some rooms block-start, some candidates arrive late.

Block arrival produces the highest instantaneous load and is the pattern that most often breaks systems.

---

## 5. Decisions the university must make

Each decision below is required before the team can design a valid test. Nothing here is pre-filled.

| ID | Decision | Why it is needed | Who decides |
| --- | --- | --- | --- |
| D-01 | The approved peak concurrent active examination sessions | The primary G-05 target. | Registrar + Examination Office + ICT |
| D-02 | The largest single examination by eligible candidates | Bounds the roster, grading and report load. | Registrar / Examination Office |
| D-03 | The expected maximum number of simultaneous examination starts | Sizes the login and start spike. | Examination Office |
| D-04 | The maximum number of examinations running at the same time | Decides whether load adds up across papers. | Examination Office |
| D-05 | The expected count of concurrent staff and administrative users | Sizes background and reporting load. | Examination Office + ICT |
| D-06 | Required response time, stated per action | Defines "fast enough". Needed per action, not as one average. | Examination Office + ICT |
| D-07 | Required submission reliability | Defines the acceptable failure rate at the deadline. | Examination Office |
| D-08 | Required operating duration at peak | One 60-minute paper, or a full day of back-to-back papers. | Examination Office |
| D-09 | Required safety margin above the expected peak | Protects against a larger-than-expected cohort. | ICT + Registrar |
| D-10 | The approved test environment | Says whether a staging host must match production, and who pays for it. | ICT Directorate |
| D-11 | Contingency expectation | What the university will do if capacity is exceeded: queue admissions, split rooms, extend windows, or accept degradation. | Registrar + ICT |
| D-12 | Whether mobile phones are a supported examination client | Changes browser, focus and network assumptions, and affects finding AUD-12. | Examination Office + ICT |

**Decision D-06 needs special care.** One number will not work. The university should state, at minimum, acceptable response time for: login, opening an examination, saving an answer, submitting, and loading a report. Saving and submitting matter most. A candidate can wait two seconds for a page and cannot tolerate a lost answer.

**Decision D-11 must be written down.** Every system has a limit. The difference between a controlled limit and an incident is whether the university agreed in advance what to do when the limit is reached.

---

## 6. Operational scenarios to consider

The university should read each scenario and state whether it is realistic. A target based on the wrong scenario produces a test that passes and an examination that fails.

| # | Scenario | What it stresses | Question for the university |
| --- | --- | --- | --- |
| S-01 | A normal examination: one course, one sitting, 40–80 candidates | Baseline behaviour, autosave, grading | Is this the common case? How many candidates typically sit one paper? |
| S-02 | A large compulsory examination: a university-wide or college-wide course | Login spike, start spike, database connection count, autosave throughput | Which courses are compulsory for a whole college or year group? How many candidates? |
| S-03 | Several examinations starting at the same hour | Aggregate load, shared database, CPU and memory contention | How often does the timetable put papers at the same hour? How many at once? |
| S-04 | Candidates reconnecting after network interruptions | Session restore, refresh, repeated login, answer reload | Does campus Wi-Fi or lab power fail often? What do invigilators do? |
| S-05 | Peak submission near the deadline | Submission burst, transaction contention, timer enforcement | Do candidates submit early or at the last minute? Is there a warning period? |
| S-06 | A candidate's device fails mid-examination | Recovery of acknowledged answers, resume, incident handling | Is device replacement available? What is the policy? |
| S-07 | Grading immediately after the examination | Grading script query cost, report and export load | Do instructors grade while other examinations still run? |
| S-08 | Result publication during the teaching day | Publication transaction, student result views, notifications | Is publication immediate or scheduled out of hours? |

Scenario S-02 and S-03 together usually decide the real target. Scenario S-05 decides whether the target is trustworthy.

---

## 7. Safety margin

A margin is extra capacity held above the expected peak. Without it, any surprise — a larger cohort, a room change, a resit — becomes an incident.

The university must choose a rule. Three common rules:

| Option | Rule | Effect |
| --- | --- | --- |
| M-1 | Percentage margin above the approved peak | Simple to state and to test. Percentage to be chosen by the university. |
| M-2 | Margin equal to one additional examination window | Covers a timetable clash or an extra paper starting mid-window. |
| M-3 | No margin; run at the approved peak only | Cheapest. Any overshoot is unplanned degradation. |

**No option is recommended here.** The team will test at the approved peak, and separately report the highest load the system sustained before breaching the approved performance expectations. That second figure tells the university how much real headroom it bought, whatever rule it chooses.

The margin must be recorded as a decision (D-09), not left implicit. If the university chooses M-3, that choice should be stated in the approval record so it is not later mistaken for an oversight.

---

## 8. Assumptions that need university confirmation

These are engineering assumptions currently in use. Each one affects the capacity result. Each one needs a yes or a correction.

| # | Assumption in use | Needs confirmation |
| --- | --- | --- |
| A-01 | One examination window lasts 60 minutes | Real durations per examination type |
| A-02 | The client saves answers about every 10 seconds | Real save interval and payload size per question type |
| A-03 | Each candidate uses one browser tab on one device | Real device and browser, including any mobile use |
| A-04 | Candidates reach the server over the campus network | Real network path, proxy, NAT and bandwidth per room |
| A-05 | Many candidates may share one public IP address | Affects login rate limits; shared-campus NAT must be reviewed |
| A-06 | Staff load is about 20 concurrent staff during a peak window | Real invigilator, officer and grader counts |
| A-07 | Reports and exports are used during, not only after, examinations | Real reporting behaviour |
| A-08 | The display timezone is `Africa/Addis_Ababa` | Confirmed display timezone; related to finding AUD-13 |
| A-09 | Grading and publication happen after the window closes | Real grading and publication timing |
| A-10 | The database holds one academic year of live data at launch | Real starting data volume and growth per semester |
| A-11 | Mobile phones are not a supported examination client | Decision D-12 |
| A-12 | Maintenance windows can be scheduled with no active attempts | Real maintenance policy |

Two assumptions deserve early attention. **A-05** matters because the system limits login attempts per email and per IP address; a campus that puts hundreds of candidates behind one address may hit that limit for reasons unrelated to capacity. **A-12** matters because the deployment procedure cannot pause an examination deadline; maintenance during an active attempt is unsafe.

---

## 9. Decision record

To be completed by the approving university office or committee. **All fields are blank. No approval has been given.**

| Field | Entry |
| --- | --- |
| Approved peak concurrent examination candidates (D-01) | |
| Expected maximum simultaneous examination starts (D-03) | |
| Expected number of concurrent examination sessions (D-04) | |
| Expected supporting staff and administrative users (D-05) | |
| Maximum single examination by eligible candidates (D-02) | |
| Required response time — login | |
| Required response time — opening an examination | |
| Required response time — saving an answer | |
| Required response time — submitting | |
| Required response time — reports and exports | |
| Required submission reliability (D-07) | |
| Required operating duration at peak load (D-08) | |
| Required capacity safety margin (D-09) | |
| Approved testing environment (D-10) | |
| Contingency expectation if the target is exceeded (D-11) | |
| Mobile client supported for examinations (D-12) | |
| Assumptions confirmed or corrected (A-01 to A-12) | |
| Scenarios confirmed as realistic (S-01 to S-08) | |
| Approved by (university office or committee) | |
| Decision date | |
| Authorized approver name and designation | |
| Signature or formal approval reference | |

**Record rules**

- An entry in this table is valid only with a name, a designation, a date and a signature or formal reference.
- A verbal or email agreement is not a signed decision. If the university records decisions by minute, the minute reference is the approval reference.
- Any field left blank is an open item, not an implied default.
- This table does not close gate G-05. It supplies the target that G-05 is tested against.

---

## 10. Engineering work after approval

This section is written for the team, so that an approved target becomes a repeatable test. It separates **confirmed requirements** (from the university decision) from **proposed engineering parameters** (the team's test design, which the university may change).

### 10.1 Confirmed requirements — supplied by the decision record

Only these come from the university:

- peak concurrent candidates (D-01);
- simultaneous starts (D-03);
- concurrent sessions (D-04);
- staff count (D-05);
- response time per action (D-06);
- submission reliability (D-07);
- operating duration (D-08);
- safety margin (D-09);
- approved test environment (D-10);
- contingency rule (D-11).

Let **N** be the approved peak concurrent candidate count. Every test parameter below is expressed relative to N. No number is fixed here.

### 10.2 Proposed test workload

| Phase | Workload | Parameter | Status |
| --- | --- | --- | --- |
| Login and start | Candidates authenticate, fetch CSRF cookie, open the examination, start an attempt | N sessions, arrival pattern per §4.1 | Proposed |
| Steady state | Open attempts, question navigation, periodic saves | N concurrent, one save per candidate per save interval (A-02) | Proposed |
| Save volume | Answers written per candidate per minute, batched to the documented chunk limit | Derived from A-02 | Proposed |
| Deadline traffic | Submissions concentrated in the final minutes | A stated share of N submitting within a short window | Proposed; share must come from S-05 |
| Grading load | Grading script and result workspace use after the window | A stated number of concurrent graders | Proposed; needs S-07 |
| Reporting load | Report and export requests during the window | A stated number of officers | Proposed; needs A-07 |
| Duration | Sustained run at peak, plus a full-window run | At least the longest approved window (D-08) | Proposed |
| Ramp | Gradual increase to N, then hold | Ramp length stated in the test plan | Proposed |

**Test data**

- Synthetic candidates only, with generated names and no real student data.
- One or more examinations sized to D-02, with a realistic paper length.
- Attempt limit 1, published weight and rounding as configured.
- No reuse of any real student account.

**Isolation from the UAT dataset**

- The test must run on a separate database schema on a separate host.
- It must never write to `wu_examination_uat`.
- The preserved UAT records — attempt 1 submitted at `2026-12-08 14:07:16`, its six grade revisions, result version 1 and the single live publication — must remain untouched and must be re-checked afterwards.
- The test environment must not share a MySQL instance, a scheduler or a mail service with the UAT or production environment.
- The test must be identifiable in logs by a run identifier, so its rows are never mistaken for academic records.

### 10.3 Metrics to collect

| Layer | Metric |
| --- | --- |
| HTTP | Status distribution, error rate, throughput, P50/P95/P99 per endpoint |
| Application | Requests per second, PHP-FPM active and idle workers, queue depth and wait time, request duration |
| Database | Connections used versus allowed, slow queries, lock waits and deadlocks, InnoDB buffer pool hit rate, rows read per save |
| Host | CPU per core, load average, free memory, swap use, disk I/O wait, disk free space |
| Examination behaviour | Saves acknowledged, saves lost, duplicate submissions, rejected submissions, timer rejections |
| Recovery | Behaviour after an induced disconnect: what survives, what fails, how long recovery takes |

### 10.4 Proposed pass criteria

These thresholds are engineering proposals. The university's D-06 and D-07 values replace them where they differ.

- Zero HTTP 5xx responses during the measured window.
- Zero lost acknowledged saves.
- Zero duplicate submissions; every retry returns the documented idempotent result.
- Zero deadlocks.
- Error rate below the university's stated limit.
- Response time for save and submit within the university's stated limits at P95.
- No candidate blocked from submitting by a capacity fault.
- Test environment stable for the full approved duration, with no restart.
- Headroom figure reported separately, so the university can compare it with its chosen margin.

A run that fails one criterion is a failed run. It is not "mostly passed".

### 10.5 Evidence to retain

- Raw load output, unedited.
- The test plan, with N and every parameter, dated and versioned.
- Host specification and configuration of the test environment.
- Database slow-query log and FPM status samples.
- Percentile tables per endpoint.
- Row counts before and after, and the UAT integrity comparison.
- Tester name, date, and the exact source and client build identifiers.
- A SHA-256 manifest of the evidence folder.

### 10.6 Sequence

1. University signs the decision record.
2. Team writes the test plan against N and the approved environment.
3. ICT provisions the approved environment; the team verifies it matches the plan.
4. Team runs a small calibration run to confirm the harness works.
5. Team runs the full peak and length test.
6. Team runs the disconnect and reconnection scenario.
7. Team publishes results, including failures.
8. University reviews the result against its own criteria and signs G-05, or rejects it.

Steps 1 to 8 must happen in this order. A test run before an approved target has no acceptance meaning.

---

## 11. Release-gate traceability

| G-05 requirement | Existing evidence | Missing university decision | Required approval | Subsequent engineering test | Evidence needed to close | Current status |
| --- | --- | --- | --- | --- | --- | --- |
| Query-count measurements | Grading 60 queries, student results 11 queries; constant across size; regression tests | None | None | Already satisfied; repeat after any query change | Test output | Measured |
| 50/100 read load results | 50/50 and 100/100 HTTP 200; P95 1,563 ms and 2,940 ms; **6 client processes** | Whether this scale is meaningful | None | Superseded by the full test | Existing logs | Measured, limited |
| Approved load and latency targets | None. `approved_latency_target: null` | D-01, D-03 to D-09 | Registrar, Examination Office, ICT | None until approved | Signed decision record | **Missing** |
| 500-candidate staging run executed | Plan only; no run | Whether 500 is the right figure at all | The university, by setting N | Mixed read/write, submission burst, staff load, at N | Raw output, percentiles, host spec | **Not executed** |
| Soak results | None | D-08 operating duration | Examination Office | Sustained run for the approved duration | Run log over full duration | **Not executed** |
| Disconnect and reconnect results | Recovery behaviour described in requirements, not measured under load | S-04 realism | Examination Office | Induced disconnect during peak | Acked-save survival, recovery timing | **Not executed** |
| Production-equivalent environment | No host specified; no CPU, memory, database size or worker count | D-10 | ICT Directorate | Run on the approved environment | Host spec, config, comparison with production | **Missing** |
| G-05 closure | — | All of the above | University owner named in G-05 | — | Complete evidence pack plus signature | **PARTIAL / OPEN** |

`GO_LIVE_STATUS.json` `CAPACITY` blocker: **not changed**. It remains `NOT_EXECUTED_OR_NOT_APPROVED` with no evidence reference, no approver and no approval date.

---

## 12. Final review notes

Checks performed on this document against the existing release materials.

**Unsupported numeric claims**: none added. Every figure in §2 is quoted from a named evidence file. No target is proposed. The former draft figure of 100 concurrent students with a 2-second save target appears in `NFR_BASELINE.md` as an unapproved proposal, and is not repeated as a requirement here.

**Conflicts found in the existing materials** (recorded, not edited, because this phase may not change gate documents):

1. **The gate text names 500, but the plan tests 250.** `22-production-release-checklist.md` G-05 requires a "500-candidate staging plan executed", while §5.1 of the same document describes 500 accounts and a ramp to **250 concurrent** clients. These are different claims. The gate should refer to the approved N, not to 500, once the university decides.
2. **"50 concurrent" and "100 concurrent" are 50 and 100 requests from 6 client processes.** This is accurate in the audit table but is easy to misread as 50 or 100 simultaneous users. The wording should be tightened when the capacity evidence is next revised.
3. **`batch12_evidence/production-readiness.json` records all checks passed in production mode**, including `native_dump_binary`, `native_client_binary`, `session_cookie_secure` and `scheduler_recent_heartbeat`. The live `exam:verify-deployment --production` run recorded in `20-comprehensive-end-to-end-audit.md` §21.7 reports 8 failures, including those four. Both files exist in the package. Reviewers must not cite the stored JSON as current production readiness. This is an evidence-consistency problem, not a capacity result.
4. **500 is an engineering test figure, not a requirement.** It appears first as a test plan. Nothing in the university materials approves it. The earlier draft figure was 100. The system therefore has two different unofficial numbers in circulation, and no approved one. This document resolves the ambiguity by requiring the university to set N.

**Duplicated or contradictory requirements**: §10.4 pass criteria intentionally restate the thresholds in `22` §5.1 so that the test design is self-contained. Where the university's D-06 or D-07 values differ, the university values take precedence; that precedence is stated in §10.4.

**Missing approval fields**: the decision record in §9 carries every field requested for the phase, all blank. No name, designation, date or reference is pre-filled.

**Claims that imply the gate has passed**: none. §1, §11 and §12 state PARTIAL and OPEN. `GO_LIVE_STATUS.json`, `FR_ACCEPTANCE.csv` and `NFR_ACCEPTANCE.csv` are unchanged.

**What is still missing before a valid capacity test can be designed**: D-01, D-03 to D-11, confirmation of A-01 to A-12, realism of S-01 to S-08, and an approved test host. Until then, no test can be scored, and any result would be an observation without a pass rule.

---

## 13. Status statement

- Gate G-05: **PARTIAL**. Not passed. Not closed.
- `CAPACITY` blocker: **NOT_EXECUTED_OR_NOT_APPROVED**. Unchanged.
- University concurrency target: **not approved**. No number is recommended by this document.
- Production authorization: **BLOCKED**, as recorded in `22-production-release-checklist.md` §6.
- This document prepares a decision. It does not make one.

**Next action**: submit §9 to the Registrar, Examination Office and ICT Directorate. When a signed decision record exists, attach it to this document and begin §10.
