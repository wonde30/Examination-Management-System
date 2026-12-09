# Batch 2 API and frontend handoff

Base business prefix: `/api/v1`. JSON success/error/pagination/request-ID envelopes remain compatible with Batch 1. Core methods: GET list/detail, POST create (201), PATCH update (200), and DELETE only where explicitly listed. IDs are returned by the API; never assume seeded numeric IDs.

## Authentication

| Method | Path | Access |
|---|---|---|
| GET | /sanctum/csrf-cookie | Framework support route outside /api/v1; sets CSRF/session cookies |
| POST | /api/v1/auth/login | Stateful frontend, CSRF verification and login throttles |
| GET | /api/v1/auth/me | Valid active cookie session |
| POST | /api/v1/auth/logout | Valid active cookie session and CSRF verification |

Login payload:

```json
{"email":"your-account@example.test","password":"your own password"}
```

Login/me returns id, name, email, active flag, assigned role/scope context (including permission_codes on each assignment), capability codes and own student/instructor profile identifiers. It returns no password, auth_version or token. Invalid credentials and inactive accounts use the same INVALID_CREDENTIALS/401 message. A stale/revoked session returns UNAUTHENTICATED/401. No registration or self-service reset-email endpoint exists.

Use your existing Axios client with backend-root baseURL (not a baseURL that prepends /api/v1 to the CSRF route):

```ts
const http = axios.create({
  baseURL: 'http://localhost:8000',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})
await http.get('/sanctum/csrf-cookie')
await http.post('/api/v1/auth/login', { email, password })
const { data } = await http.get('/api/v1/auth/me')
```

This is integration guidance, not a bundled frontend. Browser Origin/Referer identifies the configured stateful frontend. Non-browser clients must explicitly retain cookies, request the CSRF cookie, URL-decode its value and send X-XSRF-TOKEN. Cookies/tokens are runtime secrets; do not put them into source or logs. After login/logout, use the refreshed cookie values because sessions/CSRF tokens rotate. Bearer Authorization headers are deliberately rejected; Sanctum's bearer-token lookup is disabled so no missing PAT table is queried.

Security defaults: 5 login requests/minute per normalized email+IP and 300/minute per IP. These are configurable security defaults, not university policy or proven campus capacity. Review shared-campus NAT traffic before deployment. Business API throttling remains per authenticated user; health probes are exempt.

## Accounts and access

| Method | Path | Capability/scope |
|---|---|---|
| GET/POST | /users | users.view / users.manage, global |
| GET/PATCH | /users/{id} | users.view / users.manage, global |
| PUT | /users/{id}/password | users.reset_password, global |
| GET | /roles | access.view; actor catalog and allowed scope modes |
| GET | /permissions | access.view; reference and action-capability catalog |
| PUT | /roles/{id}/permissions | access.manage, global |
| GET | /users/{id}/role-assignments | access.view, global |
| POST | /users/{id}/role-assignments | access.manage, global; create or update the user/role pair |
| DELETE | /users/{id}/role-assignments/{assignment} | access.manage, global; assignment must belong to that user |

Create account: name, email, password, password_confirmation, optional is_active. Update account: name/email/is_active only. Roles/profiles cannot be mass-assigned through account payloads. Provision them through their dedicated endpoints. Updating email or active state increments the session generation; password reset increments it and deletes stored sessions. Changing your own email/password can therefore require a fresh login.

Role permissions payload: `{"permission_ids":[...actual IDs...]}`. Role assignment payload:

```json
{"role_id":123,"scope_mode":"unit","unit_ids":[456]}
```

The numbers are illustrative placeholders, not seeded IDs. Read actual IDs from authorized catalog/unit endpoints. Unit scope needs units; other modes must have none. Student=self, Instructor=assigned, Department Head=department units, Dean=college units. See BATCH2_ACCESS.md for all mode restrictions.

## Academic resources

Each resource below supports GET collection, GET /{id}, POST, PATCH /{id}. Only the final column adds DELETE. Inputs are exact scalar columns; related labels are not copied into storage.

| Resource | POST fields (optional state noted) | DELETE |
|---|---|---|
| academic-units | academic_unit_type_id, code, name, parent_id for department; optional is_active | No; deactivate |
| programs | academic_unit_id, code, name; optional is_active | No; deactivate |
| academic-years | code, starts_on, ends_on | Only when unused |
| semesters | academic_year_id, code, starts_on, ends_on | Only when unused |
| courses | academic_unit_id, code, name; optional is_active | No; deactivate |
| program-courses | program_id, course_id | Only before an offering uses the mapping |
| sections | program_id, code, cohort_year; optional is_active | No; deactivate |
| students | user_id, student_number | No; deactivate account separately |
| instructors | user_id, employee_number | No; deactivate account separately |
| student-program-enrollments | student_id, program_id, entry_year; optional status | No; withdraw/complete |
| section-memberships | student_program_enrollment_id, section_id, semester_id | Only without relevant course enrollment |
| course-offerings | course_id, section_id, semester_id; optional status | No; close |
| course-enrollments | course_offering_id, student_id; optional status | No; withdraw/complete |
| instructor-assignments | course_offering_id, instructor_id | Unassign current responsibility; audit retained |

GET /academic-unit-types returns the two seeded proposal types. Profile resource IDs are user_id; the response also provides a consistent id field. Academic dates use YYYY-MM-DD. Use actual MySQL record IDs. PATCH uses only supplied allowed fields; unsupported body fields are rejected. Identity-bearing associations cannot be repointed after use; some are immutable immediately. See BATCH2_RULES.md.

List parameters: page, per_page (1..100), search (max 200), direction (asc/desc), and a resource-specific sort allowlist. Allowed FK/status/state/year filters are the resource's fields listed in AcademicRegistry. Boolean query filters use 1/0. Omit blank search fields. Do not sort by columns that are absent from a resource; students/instructors use user_id/student_number/employee_number, not a physical id column. The current registry is the exact allowlist.

Profile DTOs expose authorized roster identity. Student email is included only for the student themself or a global users.view manager. Instructor-assignment DTOs provide the teacher name without serializing their full account/profile. The backend never treats an unfiltered model->toArray() as a student-safe authorization boundary.

## Suggested provisioning order

1. Administrator signs in with cookies.
2. Create college/department, program, course, program-course mapping, academic year/semester and section.
3. Create user accounts, then student/instructor profiles through the dedicated endpoints.
4. Assign validated roles/scopes explicitly. Unassigned profiles are not granted rights by their existence.
5. Create student-program admission and matching semester section membership.
6. Create course offering, enroll matching students and assign an authorized active instructor.

Each API action is transactional and audited. A multi-request provisioning sequence is not a single transaction across HTTP calls: if a later request fails, the already created identity remains valid but has only its explicitly assigned rights. The frontend should show the failed step and retry it; do not silently recreate the account or invent an all-or-nothing batch guarantee.

## Audit and probes

GET /audit-logs supports page/per_page, actor_id, exact action, from/to UTC calendar dates. GET /audit-logs/{id} returns authorized evidence only. Unit scope uses immutable normalized unit links; global identity/access events require global audit access, except an auditor's own events. Historical rows without recorded unit context remain global-only; no false backfill is invented. No audit create/update/delete route exists.

GET /health and /ready preserve Batch 1 behavior. Readiness checks DB/basic schema; exam:verify checks the complete current table manifest. No dashboard, examination or grading placeholder routes are introduced.
