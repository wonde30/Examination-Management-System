# Batch 8 API and authorization changes

No new endpoint, mutation request attribute, migration, reference role, question type or package is introduced. All existing routes remain. Authentication stays first-party Sanctum session cookies with CSRF and credentialed Axios; no localStorage token or bearer-token flow is added.

Additive presentation fields:

- Academic list/detail/create/update records: `capabilities.update`, `capabilities.delete`, and `references` keyed by visible foreign-key field. Capability checks use that exact resource’s `.manage` grant. Lists batch their writable-ID query; relationship labels batch one scoped query per referenced field instead of one request per row. Existing fields and pagination remain.
- Question/category lists: `capabilities.update` for categories; `capabilities.revise`, `capabilities.archive`, `capabilities.keys`, `latest_prompt` (up to 240 characters) and existing `latest_version_no` for questions. The writable question check uses manage scope plus existing author/global/unit rules; key scope uses its own grant. Latest versions and capability IDs are batched, replacing the old per-row maximum-version query. No answer, key, explanation or unrelated profile data is added to listings.

The Vue client uses the same existing endpoints documented in BATCH2_API.md and BATCH3_API.md. Profiles use their `user_id` primary keys. Foreign labels require the referenced resource’s own `.view` grant and scope. A raw foreign ID already belonging to a visible record can remain visible even when its referenced label is not authorized.

Public route paths: `/academic`, `/profiles`, `/enrollments`, `/accounts`, `/questions`, and `/academic/{resource}` for each registry-defined academic resource. The resource paths are static route definitions generated from an allowlisted TypeScript registry, not arbitrary server table names. All routes remain authenticated; account administration requires global account-view scope. Read-only actors get visible scoped lists without create/edit/removal controls.

Frontend hints are not security boundaries. Existing Laravel policies, controller authorizations, scope queries, active-session checks, transaction coordinator, relational/historical validation, audit writes and immutable version constraints remain unchanged. Cross-grant scope union is not used. The updater preserves existing customized grants rather than restoring default permissions.

Technology references checked for this batch:
- https://github.com/laravel/docs/blob/13.x/sanctum.md
- https://vuejs.org/guide/essentials/forms
- https://vuejs.org/guide/typescript/overview

These sources describe the retained cookie/CSRF and Vue/TypeScript form architecture. Runtime execution evidence, rather than documentation claims, is recorded in BATCH8_VERIFICATION.md.
