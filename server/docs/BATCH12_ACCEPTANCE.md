# Whole-system acceptance procedure

The supplied proposal has 38 FR statements, eight actors and five question types. It does not supply a numbered, approved measurable NFR register. FR_ACCEPTANCE.csv preserves every original requirement statement and maps each to source tests, an actionable manual procedure and its expected result. NFR_ACCEPTANCE.csv continues the earlier candidate quality goals; numerical capacity/RPO/RTO and user acceptance remain unapproved until recorded by the responsible reviewers.

## Test approach and evidence

The industrial project guideline sections 4.1–4.3 request implementation, an explicit testing approach and functional test specifications with procedure/input/expected result/pass or fail. This package provides unit tests (isolated Vue/PHP rules), integration/white-box tests (MySQL constraints/transactions/scopes), boundary cases (marks/dates/limits/revisions/deadlines), and real HTTP black-box browser journeys. Actual results are in BATCH12_VERIFICATION.md. Human UAT is a separate decision, never inferred from passing automated tests.

Before testing, create isolated representative academic records and review the university’s actual authorization policy. Do not use fabricated accounts as real university evidence. Test with a calculator, a different reviewer and a separately authorized publisher. Actors and supported initial scopes are in RBAC_INITIAL_DEFAULTS.csv; this describes implemented defaults, not a ratified university policy. Roles and direct grants remain dynamic.

## Ordered acceptance walkthrough

1. Authentication and accounts (FR-01–03): login/logout; session rotation; deactivation/reset/revocation; direct grants; safe deep-link redirects; 401/403; full eight-actor checks. Confirm no bearer token/local browser auth store. Test a global read grant combined with narrower write grants and another unit.
2. Academic facts (FR-04–07/38): hierarchy, program/course/section, periods, profiles, admissions/membership, enrollment and offering assignments. Test duplicates, cycles, out-of-unit IDs and invalid historical relationships. Record actual fixtures and results without exposing passwords.
3. Bank and paper (FR-08–15): all five types, exact question versions, mark totals, availability/configuration, eligibility and independent review/release. Try stale draft tokens, self-review, invalid windows and protected mutations after attempts exist. A metadata-only actor must not receive the paper/keys.
4. Delivery (FR-16–21/29): upcoming/own access, explicit start/resume and retake, fixed persisted randomized order, all answer controls, false/whitespace/partial matching, periodic saves, reload, offline/reconnect, exact uncertain-save replay, both conflict choices and final flush-before-submit. Change the workstation clock and disconnect past deadline. Only acknowledged saves are guaranteed to survive reload; no durable unsent/offline examination store is promised.
5. Grading/results (FR-22–27): supported objective rules, human subjective marks, append-only reasoned corrections, stale revision, exact decimal totals/pinned scale, missing grades, independent request-changes/approval, stale inputs, separate publication, atomic replacement and revocation. Students use stable results.id and receive no answer script/feedback/key/reviewer data.
6. Operations (FR-28–38): separate report/content/export grants, real PDF/XLSX/CSV, formula escaping, scoped notifications, dashboard widgets, immutable history/audit list/detail and native backup/isolated restoration. Test another student/unit, missing grants and tampered recovery proof. Console backup/restore requires its own global manage grant; metadata access is insufficient.
7. Deployment boundary: test the built SPA deep links over the actual HTTPS/proxy topology, credentialed origins, cookies, CSRF rejection, logout, private path denial, CSP, cache headers, request IDs, schema readiness, scheduling/worker behavior and signed restore. See BATCH12_DEPLOYMENT.md.

For each FR CSV row, record the actual input/setup, observed result, tester/date and defect reference. Only the institution’s authorized reviewer fills its UAT status/signature. A defect blocks its affected criterion even if a related automated test passed. Record accepted deviations explicitly rather than deleting requirements.

## Nonfunctional gates

Approve real simultaneous-user/mixed-workload and percentile/error targets before a capacity decision. Repeat the bounded synthetic probe on production-equivalent hardware/network, then execute a representative ramp/soak/disconnect/reconnect plan. This package’s burst result is not a campus capacity/SLA guarantee.

Approve RPO/RTO/retention; measure representative backup/restore volume and duration, test encrypted offsite retrieval and preserve the required key. Validate logging, alerts, disk/DB growth, scheduler backlog and incident ownership. Heartbeat means scheduler invocation, not success of all tasks. Readiness checks configuration and schema prerequisites, not public DNS/certificate trust or every operational service.

Run keyboard-only tasks, zoom/reflow, screen-reader announcements, contrast, focus/validation and device/browser checks with representative users. The included labels/live states/mobile checks are evidence of patterns, not WCAG certification. Validate authorized accounts on Windows/browser versions actually used by the university.

## Academic report handover

Guideline chapter 3.4.3 can use the actual deployment topology described in BATCH12_DEPLOYMENT.md. Chapter 3.4.5 should reference dynamic scopes, server authorization and separation of review/publication. Chapter 4 should describe this implementation, test approach, test-case CSV and observed evidence; do not copy the guideline’s bookstore example or claim interviews/UAT never performed. Chapter 5 should state measured outcomes and the real remaining deployment/acceptance limits. Annexes may reference advanced source examples: GradingAccess.php, ExaminationAttempts.php, ResultWorkflow.php, DatabaseRecovery.php and TrustConfiguredProxies.php. Actual university forms/permissions/declarations must be supplied by their owners, not invented here.
