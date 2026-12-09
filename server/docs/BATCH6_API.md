# Batch 6 REST contract
All routes below use /api/v1, the existing JSON envelope, session authentication and server authorization. Existing API contracts remain. Validation failures use the existing error structure. New metadata/options are scoped server-side.

| Method | Path | Purpose |
|---|---|---|
| GET | /dashboard | Permission-scoped real counters |
| GET | /notifications | Own paginated inbox |
| PATCH | /notifications/{id}/read | Mark own notice read |
| GET | /announcements | Currently published audience-visible items |
| POST | /announcements | Validated draft, scoped audience |
| POST | /announcements/{id}/publication | Publish/retract with current authorization |
| GET | /announcement-options | Scoped role/unit/offering selector data |
| GET | /managed-announcements | Own drafts/history or global management view |
| GET | /report-examinations | Paginated accessible examination selector |
| GET | /reports/examinations/{id}/{kind} | Paginated report rows |
| GET | /reports/examinations/{id}/{kind}/export/{format} | Real binary/text export |
| GET | /backup-runs | Restricted operation metadata |
| GET | /users/{id}/direct-permissions | Direct grant assignments |
| PUT | /users/{id}/direct-permissions/{permission} | Add/change validated scope |
| DELETE | /users/{id}/direct-permissions/{permission} | Remove direct grant |

kind: schedule, history, participation, answers, results. format: csv, xlsx, pdf. Export responses are files, not JSON envelopes; errors remain JSON. Frontend decodes Blob error responses. See the concrete request validation in CommunicationController and DirectPermissions and executable BatchSixOperationsTest for exact field contracts; do not invent university data to fill IDs.

Direct grant payload example: {"scope_mode":"unit","unit_ids":[123]}; 123 must be an existing authorized academic unit. Global/self/assigned grants require an empty unit_ids list. Announcement payload and publication state fields are mirrored exactly by the bundled Vue page and feature tests.

JSON report extraction is bounded at 2,000 rows, page size at 100. Exports are bounded at 1,000 rows and 2 MiB of serialized report text. Over-limit requests fail explicitly, without quietly dropping rows. PDF refuses cells beyond 200 characters or five newline breaks; use CSV/XLSX for long answer text. XLSX splits long values into 14,000-code-point parts, repeating identity fields and identifying text parts. CSV neutralizes formula-like values; XLSX uses inline text cells. PDF content is escaped, remote resources/PHP/JavaScript disabled, fonts local.

## Announcement requests
Draft creation POST /announcements accepts title (required, <=255), body (required, <=30000), audience_mode (global or targeted), optional role_ids (distinct existing IDs, <=8), unit_ids and course_offering_ids (distinct existing IDs, <=100 each), and nullable expires_at in UTC YYYY-MM-DDTHH:mm:ssZ format. Global mode rejects target lists. Targeted mode requires at least one target dimension. A future expiry is required when supplied. Draft response is data.id and data.published_at=null.

POST /announcements/{id}/publication accepts {"action":"publish"} or {"action":"retract"}; response contains data.id and data.published. Target selections are checked again against current permission scope at publication. There is no content-edit/delete endpoint in this batch; create a corrected draft and retract the old publication.

PATCH /notifications/{id}/read requires no content fields. Repeating the operation is safe. List routes use the existing page/per_page contract. Direct grants return the refreshed assignments; role assignment and role permission editing retain the earlier Batch 2 endpoints and contract.

## Implementation order
1. Install the preserved backend plus new migration; run seeding and verification.
2. Configure Sanctum/CORS session origins, create a real administrator and prove cookie login/logout.
3. Review role capabilities; validate direct grant scope and restricted-account requests.
4. Start the Vue client and validate bootstrap, navigation guards and forbidden routes.
5. Create a real scoped draft, publish it, check the intended recipient inbox and retract it.
6. Start schedule processing and confirm deduplicated in-app reminders.
7. Load an authorized examination report, then exercise its separately authorized exports.
8. Configure trusted native MySQL clients; take a backup and validate an isolated empty-target restore.
9. Run backend/frontend checks, then the optional real browser smoke; record university UAT separately.
