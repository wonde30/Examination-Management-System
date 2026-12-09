# Batch 9 API and authorization changes

The same `/api/v1` REST routes, cookie/session Sanctum authentication, CSRF, credentialed Axios, MySQL PDO/Eloquent and dynamic roles/direct grants remain. No new route, permission, database field, migration or Composer/npm dependency is introduced.

## Additive examination presentation

GET examinations accepts optional bounded `search` (up to 200 characters) in addition to existing page/per_page/course_id. Search is applied inside the actor’s `examinations.view` scope. Lists retain ascending identity order and add `latest_revision` with ID, human revision number, title, state and start/end metadata. The latest summary is batched and selected by revision number, not row-ID assumptions. No paper text is added to a listing.

GET examination identity adds numeric `context` (offering, course, section and semester IDs). These are relationship identifiers for the already-authorized examination, not unrestricted profile or answer data.

Revision responses add `is_latest`, `context` and `capabilities`: paper, edit_settings, edit_paper, submit, review, schedule, publish, unpublish, cancel, clone, eligibility_view and eligibility_manage. Each hint uses the same permission-specific offering scope as its existing command. Independence checks reflect creator and recorded draft/settings/composition/clone editor history. Hints also consider latest revision, state, approval, time and recorded attempts where relevant. They are UI hints, not a promise that every active-context/rule check has passed; commands still validate inside the existing transaction/lock protocol.

GET eligibility list adds `can_update` per decision, false where manage scope is absent or attempts protect that decision. Existing decision data and pagination remain.

## Paper confidentiality fix

Previously the GET revision controller removed instructions/questions without paper-read scope, while successful authoring/transition HTTP responses could return the trusted service’s full revision array. Batch 9 applies the same safe revision presenter to create, settings update, paper replacement, clone and transition HTTP responses. Without exact `examinations.paper` scope for this examination, instructions and composition are omitted. Metadata and existing total marks remain. No answer keys or restricted explanation is introduced.

Trusted internal ExaminationAuthoring service return contracts are unchanged; other backend workflows continue to use them internally. Existing authorized paper GET still returns exact prompt/options without answer keys; review history still requires paper scope. UI paper previews never call `/keys`. This correction does not grant paper reads to managers, release actors, reviewers or metadata readers.

Existing mutation request shapes remain identical to BATCH3_API.md. In particular expected_updated_at is copied verbatim, including null and microseconds; paper replacement pins exact version row IDs; eligibility references enrollment IDs; review comments and nonapproval rules are preserved. Unknown fields remain rejected. Normalized domain tables remain untouched.

## Client routes

- `/examinations`: scoped examination list.
- `/examinations/create`: requires both examination view and manage capabilities.
- `/examinations/:id`: scoped revision workspace; tabs and actions use record-specific hints.
- `/examination-configuration`: requires configuration view; writes require global manage.

The router now supports explicit all-required permission metadata for create, preserving existing any-required navigation routes. Initial navigation, 403 recovery and window-focus permission refresh use the same resolver, including global-scope constraints. Mandatory login/forbidden redirects bypass dirty-form guards so a revoked session cannot leave a protected draft on screen; ordinary user navigation still asks before discarding. Reference selectors retain pagination and add examination-type/grading-scale support; scale labels display version numbers. No actor name or hardcoded database ID is used for frontend authorization.

Primary documentation checked:
- https://github.com/laravel/docs/blob/13.x/sanctum.md
- https://vuejs.org/guide/typescript/composition-api
- https://vuejs.org/guide/typescript/overview

These describe the retained stack architecture. Local execution results and limitations are in BATCH9_VERIFICATION.md.
