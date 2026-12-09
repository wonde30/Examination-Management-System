> Historical Batch 1 checkpoint. For current Batch 2 routes, access and updates, read BATCH2_API.md, BATCH2_ACCESS.md and the current schema dictionary.

# Models and relationship rules

There are 62 application models in app/Models, with explicit table names. Framework password-reset/session/cache/queue tables use their Laravel drivers and do not need domain Eloquent models. The machine-readable relationship directory is model_relationships.json; the full column/constraint dictionary is SCHEMA_DICTIONARY.md.

- StudentProfile and InstructorProfile use user_id as non-incrementing integer primary keys; do not expect a second profile id.
- SystemSetting uses a non-incrementing string key.
- Models have timestamps enabled only when both created_at/updated_at are declared by timestamps(6). Other models disable framework-managed timestamps; their specific event timestamps must be assigned explicitly.
- Datetimes use immutable_datetime, date fields immutable_date, booleans boolean, JSON metadata array, exact DECIMAL fields decimal:4. DECIMAL casts return strings. Later calculation services must use decimal-safe arithmetic, not binary-float totals.
- All models guard mass assignment. Future actions assign permitted validated attributes explicitly. Do not bypass this using forceFill(request()->all()) or globally unguarding models.
- User passwords use the hashed cast and are hidden together with remember_token. Restricted question explanation/key fields are hidden from generic array serialization, but future student API Resources must omit the entire answer-key graph.
- Relationship cardinalities include User→StudentProfile 1:0..1, AttemptQuestion→Response 1:0..1, ExaminationAttempt→Result 1:0..1, ResultVersion→Publication 1:0..1. Unique FKs support these distinctions. Collections remain HasMany/BelongsToMany where appropriate.
- User::roles() and Role::permissions() use the explicit role_user/permission_role tables. RoleAssignment is the ordinary model for the role_user row and its scope. There are no direct user-permission grants or implicit administrator bypass in this baseline.
- ResultVersion::grades() loads the exact selected GradeRevision identities. It deliberately does not use a latest-grade relation; a later correction must not change the old reviewed input set.
- Referenced academic/history rows cannot be deleted through FK cascades. There is no generic delete-everything endpoint or soft-delete assumption.
- user_notifications is a custom relational in-app table, not Laravel's default polymorphic notifications schema. Although User uses Laravel's Notifiable behavior, do not use the default database notification channel without a custom delivery channel/service matching this table. Notification delivery arrives in Batch 6.

## Relationships commonly used in later actions

- user → roles, roleAssignments, studentProfile, instructorProfile.
- courseOffering → course, section, semester, courseEnrollments, instructorAssignments, examinations.
- examination → courseOffering, examinationRevisions, examinationEligibilities.
- examinationAttempt → examinationEligibility, examinationRevision, attemptQuestions, result.
- attemptQuestion → examinationAttempt, examinationQuestion, response.
- response → attemptQuestion, responseChoices, responseMatches, responseText, responseBoolean, gradeRevisions.
- result → examinationAttempt, resultVersions.
- resultVersion → result, grades, resultReviews, publication.

See the actual method directory for full spellings, particularly actor foreign keys such as createdBy, reviewedBy/reviewer, gradedBy and publishedBy; do not guess names from this prose. Loading a relation is not authorization. Development lazy-loading prevention encourages explicit eager loading; production authorization and bounded-query performance still require module services and testing.
