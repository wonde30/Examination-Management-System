# Access control and initial grants

The exact eight proposal actors remain. No role-name-only super-administrator bypass exists. Policies/actions check actual action capabilities AND the scope from the same role assignment. A unit-scoped permission cannot borrow global scope from another role.

## Scope modes

| Actor | Allowed modes |
|---|---|
| System Administrator | global |
| Examination Officer | unit or global |
| Department Head | unit; selected units must be departments |
| Instructor/Lecturer | assigned course offerings |
| Student | self |
| College/Academic Dean | unit; selected units must be colleges |
| ICT Support Officer | unit or global, but no academic capability by default |
| Auditor/Quality Assurance | unit or global |

Unit scope expands to descendants. Offering/enrollment ownership follows the target section's program unit, which supports courses shared across departments. Course catalog reads may include courses linked to an owned program; course edits still require ownership. Assigned instructor scope derives from current teaching assignments. Student scope derives from own profiles/admissions/memberships/enrollments. Profile ownership is relational, not a duplicated department field.

Global reference period reads still require a capability. Period writes, initial profile/admission creation, account management and access administration require the documented global capability. Unit managers cannot create an unassociated user profile outside their visible academic context. The global administrator performs initial provisioning; delegated unit managers may update authorized existing records where permitted.

## Initial role grants

The code/config JSON is the exact reviewable matrix. Initially:

- System Administrator: all Batch 2 capabilities, including separate credential-reset capability.
- Examination Officer: academic/profile/registration reads; course-enrollment management within its assigned units/global context.
- Department Head and College/Academic Dean: scoped academic/profile/assignment reads.
- Instructor: own assigned-offering/catalog/roster reads and own instructor profile.
- Student: own profile/enrollment/academic context and relevant teacher-assignment names; no account/role administration.
- ICT Support Officer: authenticated identity only in this batch. Its technical dashboard comes later; no academic rights are silently granted.
- Auditor/Quality Assurance: scoped academic reads, role-capability catalog and read-only authorized audit evidence.

This is an explicit implementation baseline derived from the proposal, not a claim of committee approval of every permission cell. Global access managers can review/adjust grants through the protected API. The actor scope restrictions and core administrator safeguards remain enforced.

The original fr_01..fr_38/examination_review records remain requirement references. New action codes such as courses.view/courses.manage are the capabilities checked by Batch 2. Merely granting an old FR reference code does not grant an implemented operation. Later batches will add their own action capabilities within the same original FR scope.

## Revocation and safety

Capabilities are read fresh per request; small permission-query results are cached only in that request's attributes. Control-plane writes take a transaction lock, reload the actor and clear the request cache before rechecking authority. No session/JWT stores an authoritative permission list. The identity response includes permission_codes per role assignment so the frontend can match a capability to its actual scope instead of combining unrelated roles.

Deactivation, email change and password reset advance users.auth_version. The session's stored generation must match the current account, even if a concurrently saved old session row reappears or the account is later reactivated. Password resets have their own global users.reset_password capability; basic account-edit delegation alone cannot reset a privileged account password.

Account/access/academic configuration writes are serialized by a low-volume control-plane lock. It is not an exam-autosave lock and should not be copied onto later time-critical attempt writes. Future services must coordinate structural parent locks when adding dependent exam facts.

A manager cannot deactivate themself through the account endpoint. The system prevents removing the last active global access manager and retains the core administrator account/access capabilities. No public deletion of users/roles/permissions exists. Role assignments are validated rather than accepted as raw mass-assigned attributes.

Seed defaults install once using a reserved system setting. Rerunning deployment does not restore a permission deliberately revoked later. No numeric seeded ID is assumed by code.
