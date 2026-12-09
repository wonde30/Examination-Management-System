# Current combined schema dictionary

70 package tables plus the Laravel migration ledger. There are 71 migration files: the original 69 are unchanged, and Batch 2 adds auth_version and audit_log_units. MySQL 8.4 / InnoDB / utf8mb4 / UTC. Omitted nullable means NOT NULL; exact DECIMAL casts return strings. All declared FK actions are RESTRICT.

## 1. users

Authentication identities; deactivate instead of deleting academic history.

Create migration: `2026_10_27_000001_create_users_table.php`

auth_version is added by `2026_10_27_010000_add_auth_version_to_users_table.php`; its CHECK requires auth_version > 0.

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| name | `string('name', 120)` | name |
| email | `string('email', 254)` | email |
| email_verified_at | `dateTime('email_verified_at', 6)->nullable()` | email verified at (UTC) |
| password | `string('password', 255)` | Hashed using Laravel Hash; never plaintext |
| remember_token | `rememberToken()` | Laravel remember-me token |
| is_active | `boolean('is_active')->default(true)` | is active |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |
| auth_version | `unsignedInteger('auth_version')->default(1)` | Session revocation generation; introduced by Batch 2 additive migration |

Unique: email.
FKs: None.
CHECK: None in create migration.

## 2. roles

The eight proposal actors.

Create migration: `2026_10_27_000002_create_roles_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 50)` | code |
| name | `string('name', 120)` | name |

Unique: code.
FKs: None.
CHECK: None in create migration.

## 3. permissions

Named capabilities enforced through Laravel policies.

Create migration: `2026_10_27_000003_create_permissions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 100)` | code |
| description | `string('description', 255)` | description |

Unique: code.
FKs: None.
CHECK: None in create migration.

## 4. permission_role

Many-to-many capability grants.

Create migration: `2026_10_27_000004_create_permission_role_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| role_id | `unsignedBigInteger('role_id')` | References roles.id |
| permission_id | `unsignedBigInteger('permission_id')` | References permissions.id |

Unique: role_id + permission_id.
FKs: role_id → roles.id; permission_id → permissions.id.
CHECK: None in create migration.

## 5. role_user

A user may hold multiple roles; academic scope is recorded separately.

Create migration: `2026_10_27_000005_create_role_user_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| user_id | `unsignedBigInteger('user_id')` | References users.id |
| role_id | `unsignedBigInteger('role_id')` | References roles.id |
| scope_mode | `enum('scope_mode', ['global', 'unit', 'assigned', 'self'])` | Allowed values: global, unit, assigned, self |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: user_id + role_id.
FKs: user_id → users.id; role_id → roles.id.
CHECK: None in create migration.

## 6. academic_unit_types

Reference types for colleges and departments.

Create migration: `2026_10_27_000006_create_academic_unit_types_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 40)` | code |
| name | `string('name', 120)` | name |

Unique: code.
FKs: None.
CHECK: None in create migration.

## 7. academic_units

University academic hierarchy.

Create migration: `2026_10_27_000007_create_academic_units_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| parent_id | `unsignedBigInteger('parent_id')->nullable()` | References academic_units.id |
| academic_unit_type_id | `unsignedBigInteger('academic_unit_type_id')` | References academic_unit_types.id |
| code | `string('code', 40)` | code |
| name | `string('name', 120)` | name |
| is_active | `boolean('is_active')->default(true)` | is active |

Unique: code.
FKs: parent_id → academic_units.id; academic_unit_type_id → academic_unit_types.id.
CHECK: None in create migration.

## 8. user_unit_scopes

Units accessible through one role assignment.

Create migration: `2026_10_27_000008_create_user_unit_scopes_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| role_user_id | `unsignedBigInteger('role_user_id')` | References role_user.id |
| academic_unit_id | `unsignedBigInteger('academic_unit_id')` | References academic_units.id |

Unique: role_user_id + academic_unit_id.
FKs: role_user_id → role_user.id; academic_unit_id → academic_units.id.
CHECK: None in create migration.

## 9. programs

Programs owned by an academic unit.

Create migration: `2026_10_27_000009_create_programs_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| academic_unit_id | `unsignedBigInteger('academic_unit_id')` | References academic_units.id |
| code | `string('code', 40)` | code |
| name | `string('name', 120)` | name |
| is_active | `boolean('is_active')->default(true)` | is active |

Unique: code.
FKs: academic_unit_id → academic_units.id.
CHECK: None in create migration.

## 10. academic_years

Academic year date boundaries.

Create migration: `2026_10_27_000010_create_academic_years_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 30)` | code |
| starts_on | `date('starts_on')` | starts on |
| ends_on | `date('ends_on')` | ends on |

Unique: code.
FKs: None.
CHECK: ends_on >= starts_on.

## 11. semesters

Semesters within academic years.

Create migration: `2026_10_27_000011_create_semesters_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| academic_year_id | `unsignedBigInteger('academic_year_id')` | References academic_years.id |
| code | `string('code', 30)` | code |
| starts_on | `date('starts_on')` | starts on |
| ends_on | `date('ends_on')` | ends on |

Unique: academic_year_id + code.
FKs: academic_year_id → academic_years.id.
CHECK: ends_on >= starts_on.

## 12. courses

Reusable course catalogue.

Create migration: `2026_10_27_000012_create_courses_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| academic_unit_id | `unsignedBigInteger('academic_unit_id')` | References academic_units.id |
| code | `string('code', 40)` | code |
| name | `string('name', 120)` | name |
| is_active | `boolean('is_active')->default(true)` | is active |

Unique: code.
FKs: academic_unit_id → academic_units.id.
CHECK: None in create migration.

## 13. program_courses

Courses available to programs; permits shared courses.

Create migration: `2026_10_27_000013_create_program_courses_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| program_id | `unsignedBigInteger('program_id')` | References programs.id |
| course_id | `unsignedBigInteger('course_id')` | References courses.id |

Unique: program_id + course_id.
FKs: program_id → programs.id; course_id → courses.id.
CHECK: None in create migration.

## 14. sections

Student groups in a program.

Create migration: `2026_10_27_000014_create_sections_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| program_id | `unsignedBigInteger('program_id')` | References programs.id |
| code | `string('code', 40)` | code |
| cohort_year | `unsignedInteger('cohort_year')` | cohort year |
| is_active | `boolean('is_active')->default(true)` | is active |

Unique: program_id + code + cohort_year.
FKs: program_id → programs.id.
CHECK: None in create migration.

## 15. student_profiles

Student-specific identity without duplicated course or department names.

Create migration: `2026_10_27_000015_create_student_profiles_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| user_id | `unsignedBigInteger('user_id')->primary()` | References users.id |
| student_number | `string('student_number', 60)` | student number |

Unique: student_number.
FKs: user_id → users.id.
CHECK: None in create migration.

## 16. instructor_profiles

Instructor-specific identity; teaching responsibility is separate.

Create migration: `2026_10_27_000016_create_instructor_profiles_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| user_id | `unsignedBigInteger('user_id')->primary()` | References users.id |
| employee_number | `string('employee_number', 60)` | employee number |

Unique: employee_number.
FKs: user_id → users.id.
CHECK: None in create migration.

## 17. student_program_enrollments

Student admission/enrollment into a program.

Create migration: `2026_10_27_000017_create_student_program_enrollments_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| student_id | `unsignedBigInteger('student_id')` | References student_profiles.id |
| program_id | `unsignedBigInteger('program_id')` | References programs.id |
| entry_year | `unsignedInteger('entry_year')` | entry year |
| status | `enum('status', ['active', 'completed', 'withdrawn'])->default('active')` | Allowed values: active, completed, withdrawn |

Unique: student_id + program_id + entry_year.
FKs: student_id → student_profiles.user_id; program_id → programs.id.
CHECK: None in create migration.

## 18. section_memberships

Section membership for a semester.

Create migration: `2026_10_27_000018_create_section_memberships_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| student_program_enrollment_id | `unsignedBigInteger('student_program_enrollment_id')` | References student_program_enrollments.id |
| section_id | `unsignedBigInteger('section_id')` | References sections.id |
| semester_id | `unsignedBigInteger('semester_id')` | References semesters.id |

Unique: student_program_enrollment_id + semester_id.
FKs: student_program_enrollment_id → student_program_enrollments.id; section_id → sections.id; semester_id → semesters.id.
CHECK: None in create migration.

## 19. course_offerings

One course offered to one section in one semester.

Create migration: `2026_10_27_000019_create_course_offerings_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| course_id | `unsignedBigInteger('course_id')` | References courses.id |
| section_id | `unsignedBigInteger('section_id')` | References sections.id |
| semester_id | `unsignedBigInteger('semester_id')` | References semesters.id |
| status | `enum('status', ['active', 'closed'])->default('active')` | Allowed values: active, closed |

Unique: course_id + section_id + semester_id.
FKs: course_id → courses.id; section_id → sections.id; semester_id → semesters.id.
CHECK: None in create migration.

## 20. course_enrollments

Students registered for a specific course offering.

Create migration: `2026_10_27_000020_create_course_enrollments_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| course_offering_id | `unsignedBigInteger('course_offering_id')` | References course_offerings.id |
| student_id | `unsignedBigInteger('student_id')` | References student_profiles.id |
| status | `enum('status', ['active', 'withdrawn', 'completed'])->default('active')` | Allowed values: active, withdrawn, completed |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: course_offering_id + student_id.
FKs: course_offering_id → course_offerings.id; student_id → student_profiles.user_id.
CHECK: None in create migration.

## 21. instructor_assignments

Teaching responsibilities for course offerings.

Create migration: `2026_10_27_000021_create_instructor_assignments_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| course_offering_id | `unsignedBigInteger('course_offering_id')` | References course_offerings.id |
| instructor_id | `unsignedBigInteger('instructor_id')` | References instructor_profiles.id |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: course_offering_id + instructor_id.
FKs: course_offering_id → course_offerings.id; instructor_id → instructor_profiles.user_id.
CHECK: None in create migration.

## 22. question_categories

Course question-bank categories with optional hierarchy.

Create migration: `2026_10_27_000022_create_question_categories_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| course_id | `unsignedBigInteger('course_id')` | References courses.id |
| parent_id | `unsignedBigInteger('parent_id')->nullable()` | References question_categories.id |
| name | `string('name', 120)` | name |

Unique: course_id + name.
FKs: course_id → courses.id; parent_id → question_categories.id.
CHECK: None in create migration.

## 23. question_types

Exactly the five question types specified in the proposal.

Create migration: `2026_10_27_000023_create_question_types_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 30)` | code |
| name | `string('name', 120)` | name |

Unique: code.
FKs: None.
CHECK: None in create migration.

## 24. questions

Reusable bank item identity; revisions hold question content.

Create migration: `2026_10_27_000024_create_questions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| question_category_id | `unsignedBigInteger('question_category_id')` | References question_categories.id |
| author_id | `unsignedBigInteger('author_id')` | References users.id |
| status | `enum('status', ['active', 'archived'])->default('active')` | Allowed values: active, archived |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: Primary key only.
FKs: question_category_id → question_categories.id; author_id → users.id.
CHECK: None in create migration.

## 25. question_versions

Immutable version of a question once included in a reviewed examination.

Create migration: `2026_10_27_000025_create_question_versions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| question_id | `unsignedBigInteger('question_id')` | References questions.id |
| version_no | `unsignedInteger('version_no')` | version no |
| question_type_id | `unsignedBigInteger('question_type_id')` | References question_types.id |
| prompt | `text('prompt')` | prompt |
| explanation | `text('explanation')->nullable()` | Restricted answer explanation |
| created_at | `dateTime('created_at', 6)` | created at (UTC) |

Unique: question_id + version_no.
FKs: question_id → questions.id; question_type_id → question_types.id.
CHECK: version_no > 0.

## 26. question_options

MCQ options; option order is explicit.

Create migration: `2026_10_27_000026_create_question_options_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| question_version_id | `unsignedBigInteger('question_version_id')` | References question_versions.id |
| position | `unsignedInteger('position')` | position |
| body | `text('body')` | body |

Unique: question_version_id + position.
FKs: question_version_id → question_versions.id.
CHECK: position > 0.

## 27. question_choice_settings

MCQ settings; one row per MCQ version.

Create migration: `2026_10_27_000027_create_question_choice_settings_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| question_version_id | `unsignedBigInteger('question_version_id')->primary()` | References question_versions.id |
| allow_multiple | `boolean('allow_multiple')->default(false)` | allow multiple |
| grading_method | `enum('grading_method', ['exact_set'])->default('exact_set')` | Allowed values: exact_set |

Unique: Primary key only.
FKs: question_version_id → question_versions.id.
CHECK: None in create migration.

## 28. question_choice_keys

Correct MCQ option set. No comma-separated option IDs.

Create migration: `2026_10_27_000028_create_question_choice_keys_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| question_option_id | `unsignedBigInteger('question_option_id')->primary()` | References question_options.id |

Unique: Primary key only.
FKs: question_option_id → question_options.id.
CHECK: None in create migration.

## 29. question_boolean_keys

Correct answer for true/false questions.

Create migration: `2026_10_27_000029_create_question_boolean_keys_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| question_version_id | `unsignedBigInteger('question_version_id')->primary()` | References question_versions.id |
| correct_answer | `boolean('correct_answer')->default(false)` | correct answer |

Unique: Primary key only.
FKs: question_version_id → question_versions.id.
CHECK: None in create migration.

## 30. question_matching_settings

Matching layout and explicitly configured grading method.

Create migration: `2026_10_27_000030_create_question_matching_settings_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| question_version_id | `unsignedBigInteger('question_version_id')->primary()` | References question_versions.id |
| allow_right_reuse | `boolean('allow_right_reuse')->default(false)` | allow right reuse |
| grading_method | `enum('grading_method', ['manual', 'exact_pairs', 'per_pair'])->default('manual')` | Allowed values: manual, exact_pairs, per_pair |

Unique: Primary key only.
FKs: question_version_id → question_versions.id.
CHECK: None in create migration.

## 31. matching_left_items

Matching prompts.

Create migration: `2026_10_27_000031_create_matching_left_items_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| question_version_id | `unsignedBigInteger('question_version_id')` | References question_versions.id |
| position | `unsignedInteger('position')` | position |
| body | `text('body')` | body |

Unique: question_version_id + position.
FKs: question_version_id → question_versions.id.
CHECK: position > 0.

## 32. matching_right_items

Matching candidate answers.

Create migration: `2026_10_27_000032_create_matching_right_items_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| question_version_id | `unsignedBigInteger('question_version_id')` | References question_versions.id |
| position | `unsignedInteger('position')` | position |
| body | `text('body')` | body |

Unique: question_version_id + position.
FKs: question_version_id → question_versions.id.
CHECK: position > 0.

## 33. matching_keys

Correct right item for each left item.

Create migration: `2026_10_27_000033_create_matching_keys_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| left_item_id | `unsignedBigInteger('left_item_id')->primary()` | References matching_left_items.id |
| right_item_id | `unsignedBigInteger('right_item_id')` | References matching_right_items.id |

Unique: Primary key only.
FKs: left_item_id → matching_left_items.id; right_item_id → matching_right_items.id.
CHECK: None in create migration.

## 34. grading_scales

Versioned grading-scale identity; freeze when referenced.

Create migration: `2026_10_27_000034_create_grading_scales_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 40)` | code |
| version_no | `unsignedInteger('version_no')` | version no |
| name | `string('name', 120)` | name |

Unique: code + version_no.
FKs: None.
CHECK: version_no > 0.

## 35. grading_bands

Grade labels and percentage bands; no invented university thresholds.

Create migration: `2026_10_27_000035_create_grading_bands_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| grading_scale_id | `unsignedBigInteger('grading_scale_id')` | References grading_scales.id |
| label | `string('label', 30)` | label |
| lower_percent | `decimal('lower_percent', 12, 4)` | lower percent |
| upper_percent | `decimal('upper_percent', 12, 4)` | upper percent |

Unique: grading_scale_id + label.
FKs: grading_scale_id → grading_scales.id.
CHECK: lower_percent >= 0 AND upper_percent <= 100 AND upper_percent > lower_percent.

## 36. examination_types

Configurable examination types; university supplies values.

Create migration: `2026_10_27_000036_create_examination_types_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| code | `string('code', 40)` | code |
| name | `string('name', 120)` | name |
| is_active | `boolean('is_active')->default(true)` | is active |

Unique: code.
FKs: None.
CHECK: None in create migration.

## 37. examinations

Stable examination identity for a course offering.

Create migration: `2026_10_27_000037_create_examinations_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| course_offering_id | `unsignedBigInteger('course_offering_id')` | References course_offerings.id |
| code | `string('code', 60)` | code |
| created_by | `unsignedBigInteger('created_by')` | References users.id |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: code.
FKs: course_offering_id → course_offerings.id; created_by → users.id.
CHECK: None in create migration.

## 38. examination_revisions

Versioned paper, delivery settings, and scheduling approval state.

Create migration: `2026_10_27_000038_create_examination_revisions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_id | `unsignedBigInteger('examination_id')` | References examinations.id |
| revision_no | `unsignedInteger('revision_no')` | revision no |
| title | `string('title', 255)` | title |
| instructions | `text('instructions')` | instructions |
| examination_type_id | `unsignedBigInteger('examination_type_id')` | References examination_types.id |
| starts_at | `dateTime('starts_at', 6)` | starts at (UTC) |
| ends_at | `dateTime('ends_at', 6)` | ends at (UTC) |
| duration_seconds | `unsignedInteger('duration_seconds')` | duration seconds |
| attempt_limit | `unsignedInteger('attempt_limit')->default(1)` | attempt limit |
| question_order | `enum('question_order', ['fixed', 'random'])->default('fixed')` | Allowed values: fixed, random |
| weight_percent | `decimal('weight_percent', 12, 4)` | weight percent |
| grading_scale_id | `unsignedBigInteger('grading_scale_id')->nullable()` | References grading_scales.id |
| rounding_places | `unsignedInteger('rounding_places')->default(2)` | rounding places |
| status | `enum('status', ['draft', 'in_review', 'approved', 'rejected', 'scheduled', 'published', 'unpublished', 'cancelled', 'superseded'])->default('draft')` | Allowed values: draft, in_review, approved, rejected, scheduled, published, unpublished, cancelled, superseded |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: examination_id + revision_no.
FKs: examination_id → examinations.id; examination_type_id → examination_types.id; grading_scale_id → grading_scales.id.
CHECK: revision_no > 0; ends_at > starts_at; duration_seconds > 0 AND attempt_limit > 0; weight_percent > 0 AND weight_percent <= 100; rounding_places <= 4.

## 39. examination_questions

Paper composition binds an exact immutable question version.

Create migration: `2026_10_27_000039_create_examination_questions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_revision_id | `unsignedBigInteger('examination_revision_id')` | References examination_revisions.id |
| question_version_id | `unsignedBigInteger('question_version_id')` | References question_versions.id |
| position | `unsignedInteger('position')` | position |
| max_mark | `decimal('max_mark', 12, 4)` | max mark |

Unique: examination_revision_id + question_version_id; examination_revision_id + position.
FKs: examination_revision_id → examination_revisions.id; question_version_id → question_versions.id.
CHECK: position > 0 AND max_mark > 0.

## 40. examination_reviews

Append-only review decisions for an exact examination revision.

Create migration: `2026_10_27_000040_create_examination_reviews_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_revision_id | `unsignedBigInteger('examination_revision_id')` | References examination_revisions.id |
| reviewer_id | `unsignedBigInteger('reviewer_id')` | References users.id |
| decision | `enum('decision', ['approve', 'reject', 'request_changes'])` | Allowed values: approve, reject, request_changes |
| comments | `text('comments')->nullable()` | comments |
| reviewed_at | `dateTime('reviewed_at', 6)` | reviewed at (UTC) |

Unique: Primary key only.
FKs: examination_revision_id → examination_revisions.id; reviewer_id → users.id.
CHECK: None in create migration.

## 41. examination_eligibilities

Explicit eligibility decision for a registered student.

Create migration: `2026_10_27_000041_create_examination_eligibilities_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_id | `unsignedBigInteger('examination_id')` | References examinations.id |
| course_enrollment_id | `unsignedBigInteger('course_enrollment_id')` | References course_enrollments.id |
| status | `enum('status', ['eligible', 'ineligible'])` | Allowed values: eligible, ineligible |
| reason | `text('reason')->nullable()` | reason |
| decided_by | `unsignedBigInteger('decided_by')` | References users.id |
| decided_at | `dateTime('decided_at', 6)` | decided at (UTC) |

Unique: examination_id + course_enrollment_id.
FKs: examination_id → examinations.id; course_enrollment_id → course_enrollments.id; decided_by → users.id.
CHECK: None in create migration.

## 42. examination_attempts

Timed attempt bound to one released paper revision.

Create migration: `2026_10_27_000042_create_examination_attempts_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_eligibility_id | `unsignedBigInteger('examination_eligibility_id')` | References examination_eligibilities.id |
| examination_revision_id | `unsignedBigInteger('examination_revision_id')` | References examination_revisions.id |
| attempt_no | `unsignedInteger('attempt_no')` | attempt no |
| started_at | `dateTime('started_at', 6)` | started at (UTC) |
| deadline_at | `dateTime('deadline_at', 6)` | deadline at (UTC) |
| submitted_at | `dateTime('submitted_at', 6)->nullable()` | submitted at (UTC) |
| status | `enum('status', ['in_progress', 'submitted', 'auto_submitted', 'voided'])->default('in_progress')` | Allowed values: in_progress, submitted, auto_submitted, voided |

Unique: examination_eligibility_id + attempt_no.
FKs: examination_eligibility_id → examination_eligibilities.id; examination_revision_id → examination_revisions.id.
CHECK: attempt_no > 0; deadline_at > started_at; submitted_at IS NULL OR submitted_at >= started_at.

## 43. attempt_questions

Persisted question order seen in an attempt.

Create migration: `2026_10_27_000043_create_attempt_questions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_attempt_id | `unsignedBigInteger('examination_attempt_id')` | References examination_attempts.id |
| examination_question_id | `unsignedBigInteger('examination_question_id')` | References examination_questions.id |
| position | `unsignedInteger('position')` | position |

Unique: examination_attempt_id + examination_question_id; examination_attempt_id + position.
FKs: examination_attempt_id → examination_attempts.id; examination_question_id → examination_questions.id.
CHECK: position > 0.

## 44. responses

One autosaved response aggregate per displayed attempt question.

Create migration: `2026_10_27_000044_create_responses_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| attempt_question_id | `unsignedBigInteger('attempt_question_id')` | References attempt_questions.id |
| save_revision | `unsignedInteger('save_revision')->default(1)` | save revision |
| saved_at | `dateTime('saved_at', 6)` | saved at (UTC) |

Unique: attempt_question_id.
FKs: attempt_question_id → attempt_questions.id.
CHECK: save_revision > 0.

## 45. response_texts

Short-answer and essay text.

Create migration: `2026_10_27_000045_create_response_texts_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| response_id | `unsignedBigInteger('response_id')->primary()` | References responses.id |
| answer | `longText('answer')` | Student answer; may be empty |

Unique: Primary key only.
FKs: response_id → responses.id.
CHECK: None in create migration.

## 46. response_booleans

True/false response; absence means unanswered.

Create migration: `2026_10_27_000046_create_response_booleans_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| response_id | `unsignedBigInteger('response_id')->primary()` | References responses.id |
| answer | `boolean('answer')->default(false)` | answer |

Unique: Primary key only.
FKs: response_id → responses.id.
CHECK: None in create migration.

## 47. response_choices

Selected MCQ options.

Create migration: `2026_10_27_000047_create_response_choices_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| response_id | `unsignedBigInteger('response_id')` | References responses.id |
| question_option_id | `unsignedBigInteger('question_option_id')` | References question_options.id |

Unique: response_id + question_option_id.
FKs: response_id → responses.id; question_option_id → question_options.id.
CHECK: None in create migration.

## 48. response_matches

Selected right item for each answered matching prompt.

Create migration: `2026_10_27_000048_create_response_matches_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| response_id | `unsignedBigInteger('response_id')` | References responses.id |
| left_item_id | `unsignedBigInteger('left_item_id')` | References matching_left_items.id |
| right_item_id | `unsignedBigInteger('right_item_id')` | References matching_right_items.id |

Unique: response_id + left_item_id.
FKs: response_id → responses.id; left_item_id → matching_left_items.id; right_item_id → matching_right_items.id.
CHECK: None in create migration.

## 49. grade_revisions

Append-only per-response grading and correction history.

Create migration: `2026_10_27_000049_create_grade_revisions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| response_id | `unsignedBigInteger('response_id')` | References responses.id |
| revision_no | `unsignedInteger('revision_no')` | revision no |
| score | `decimal('score', 12, 4)` | score |
| method | `enum('method', ['automatic', 'manual'])` | Allowed values: automatic, manual |
| graded_by | `unsignedBigInteger('graded_by')->nullable()` | References users.id |
| feedback | `text('feedback')->nullable()` | feedback |
| graded_at | `dateTime('graded_at', 6)` | graded at (UTC) |

Unique: response_id + revision_no.
FKs: response_id → responses.id; graded_by → users.id.
CHECK: revision_no > 0 AND score >= 0.

## 50. results

Stable result aggregate for an attempt.

Create migration: `2026_10_27_000050_create_results_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| examination_attempt_id | `unsignedBigInteger('examination_attempt_id')` | References examination_attempts.id |

Unique: examination_attempt_id.
FKs: examination_attempt_id → examination_attempts.id.
CHECK: None in create migration.

## 51. result_versions

Result version identity and workflow metadata; scores and band derive from its immutable grade/paper inputs.

Create migration: `2026_10_27_000051_create_result_versions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| result_id | `unsignedBigInteger('result_id')` | References results.id |
| version_no | `unsignedInteger('version_no')` | version no |
| status | `enum('status', ['draft', 'in_review', 'approved', 'rejected', 'published', 'superseded'])->default('draft')` | Allowed values: draft, in_review, approved, rejected, published, superseded |
| calculated_by | `unsignedBigInteger('calculated_by')->nullable()` | References users.id |
| calculated_at | `dateTime('calculated_at', 6)` | calculated at (UTC) |

Unique: result_id + version_no.
FKs: result_id → results.id; calculated_by → users.id.
CHECK: version_no > 0.

## 52. result_version_grades

Exact immutable grade-revision inputs to a result version; totals calculated from these references.

Create migration: `2026_10_27_000052_create_result_version_grades_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| result_version_id | `unsignedBigInteger('result_version_id')` | References result_versions.id |
| grade_revision_id | `unsignedBigInteger('grade_revision_id')` | References grade_revisions.id |

Unique: result_version_id + grade_revision_id.
FKs: result_version_id → result_versions.id; grade_revision_id → grade_revisions.id.
CHECK: None in create migration.

## 53. result_reviews

Approval history bound to a calculated result version.

Create migration: `2026_10_27_000053_create_result_reviews_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| result_version_id | `unsignedBigInteger('result_version_id')` | References result_versions.id |
| reviewer_id | `unsignedBigInteger('reviewer_id')` | References users.id |
| decision | `enum('decision', ['approve', 'reject', 'request_changes'])` | Allowed values: approve, reject, request_changes |
| comments | `text('comments')->nullable()` | comments |
| reviewed_at | `dateTime('reviewed_at', 6)` | reviewed at (UTC) |

Unique: Primary key only.
FKs: result_version_id → result_versions.id; reviewer_id → users.id.
CHECK: None in create migration.

## 54. result_publications

Publication and revocation audit for an approved result version.

Create migration: `2026_10_27_000054_create_result_publications_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| result_version_id | `unsignedBigInteger('result_version_id')` | References result_versions.id |
| published_by | `unsignedBigInteger('published_by')` | References users.id |
| published_at | `dateTime('published_at', 6)` | published at (UTC) |
| revoked_by | `unsignedBigInteger('revoked_by')->nullable()` | References users.id |
| revoked_at | `dateTime('revoked_at', 6)->nullable()` | revoked at (UTC) |
| revocation_reason | `text('revocation_reason')->nullable()` | revocation reason |

Unique: result_version_id.
FKs: result_version_id → result_versions.id; published_by → users.id; revoked_by → users.id.
CHECK: revoked_at IS NULL OR revoked_at >= published_at.

## 55. announcements

Announcements with explicit global or targeted audience.

Create migration: `2026_10_27_000055_create_announcements_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| created_by | `unsignedBigInteger('created_by')` | References users.id |
| title | `string('title', 255)` | title |
| body | `text('body')` | body |
| audience_mode | `enum('audience_mode', ['global', 'targeted'])` | Allowed values: global, targeted |
| published_at | `dateTime('published_at', 6)->nullable()` | published at (UTC) |
| expires_at | `dateTime('expires_at', 6)->nullable()` | expires at (UTC) |
| created_at, updated_at | `timestamps(6)` | Laravel creation and last update timestamps (UTC) |

Unique: Primary key only.
FKs: created_by → users.id.
CHECK: expires_at IS NULL OR published_at IS NULL OR expires_at > published_at.

## 56. announcement_roles

Relational announcement audience membership.

Create migration: `2026_10_27_000056_create_announcement_roles_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| announcement_id | `unsignedBigInteger('announcement_id')` | References announcements.id |
| role_id | `unsignedBigInteger('role_id')` | References roles.id |

Unique: announcement_id + role_id.
FKs: announcement_id → announcements.id; role_id → roles.id.
CHECK: None in create migration.

## 57. announcement_units

Relational announcement audience membership.

Create migration: `2026_10_27_000057_create_announcement_units_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| announcement_id | `unsignedBigInteger('announcement_id')` | References announcements.id |
| academic_unit_id | `unsignedBigInteger('academic_unit_id')` | References academic_units.id |

Unique: announcement_id + academic_unit_id.
FKs: announcement_id → announcements.id; academic_unit_id → academic_units.id.
CHECK: None in create migration.

## 58. announcement_courses

Relational announcement audience membership.

Create migration: `2026_10_27_000058_create_announcement_courses_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| announcement_id | `unsignedBigInteger('announcement_id')` | References announcements.id |
| course_offering_id | `unsignedBigInteger('course_offering_id')` | References course_offerings.id |

Unique: announcement_id + course_offering_id.
FKs: announcement_id → announcements.id; course_offering_id → course_offerings.id.
CHECK: None in create migration.

## 59. user_notifications

Per-user in-app delivery and read state; deduplicates event delivery.

Create migration: `2026_10_27_000059_create_user_notifications_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| user_id | `unsignedBigInteger('user_id')` | References users.id |
| event_key | `string('event_key', 150)` | event key |
| type | `string('type', 80)` | type |
| subject | `string('subject', 255)` | subject |
| body | `text('body')` | body |
| examination_id | `unsignedBigInteger('examination_id')->nullable()` | References examinations.id |
| announcement_id | `unsignedBigInteger('announcement_id')->nullable()` | References announcements.id |
| read_at | `dateTime('read_at', 6)->nullable()` | read at (UTC) |
| created_at | `dateTime('created_at', 6)` | created at (UTC) |

Unique: user_id + event_key.
FKs: user_id → users.id; examination_id → examinations.id; announcement_id → announcements.id.
CHECK: None in create migration.

## 60. audit_logs

Append-only activity evidence; logical subject reference is deliberately polymorphic.

Create migration: `2026_10_27_000100_create_audit_logs_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| actor_id | `unsignedBigInteger('actor_id')->nullable()` | References users.id |
| action | `string('action', 100)` | action |
| subject_table | `string('subject_table', 64)` | subject table |
| subject_key | `string('subject_key', 100)` | subject key |
| request_id | `string('request_id', 100)->nullable()` | request id |
| before_data | `json('before_data')->nullable()` | Structured metadata; never core relational answers |
| after_data | `json('after_data')->nullable()` | Structured metadata; never core relational answers |
| metadata | `json('metadata')->nullable()` | Structured metadata; never core relational answers |
| created_at | `dateTime('created_at', 6)` | created at (UTC) |

Unique: Primary key only.
FKs: actor_id → users.id.
CHECK: None in create migration.

## 61. system_settings

Non-relational application configuration only.

Create migration: `2026_10_27_000101_create_system_settings_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| key | `string('key', 120)->primary()` | Unique configuration name |
| value | `json('value')` | Structured metadata; never core relational answers |
| updated_by | `unsignedBigInteger('updated_by')->nullable()` | References users.id |
| updated_at | `dateTime('updated_at', 6)` | updated at (UTC) |

Unique: Primary key only.
FKs: updated_by → users.id.
CHECK: None in create migration.

## 62. backup_runs

Metadata about actual backup/restore operations; does not itself perform backup.

Create migration: `2026_10_27_000102_create_backup_runs_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| operation | `enum('operation', ['backup', 'restore'])` | Allowed values: backup, restore |
| source_backup_id | `unsignedBigInteger('source_backup_id')->nullable()` | References backup_runs.id |
| artifact_reference | `string('artifact_reference', 255)->nullable()` | artifact reference |
| sha256 | `string('sha256', 64)->nullable()` | sha256 |
| status | `enum('status', ['queued', 'running', 'succeeded', 'failed'])->default('queued')` | Allowed values: queued, running, succeeded, failed |
| requested_by | `unsignedBigInteger('requested_by')` | References users.id |
| started_at | `dateTime('started_at', 6)->nullable()` | started at (UTC) |
| completed_at | `dateTime('completed_at', 6)->nullable()` | completed at (UTC) |
| error_message | `text('error_message')->nullable()` | error message |

Unique: Primary key only.
FKs: source_backup_id → backup_runs.id; requested_by → users.id.
CHECK: completed_at IS NULL OR (started_at IS NOT NULL AND completed_at >= started_at).

## 63. password_reset_tokens

Laravel password broker storage.

Create migration: `2026_10_27_000103_create_password_reset_tokens_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| email | `string('email', 254)->primary()` | Account email; conventional broker key |
| token | `string('token', 255)` | token |
| created_at | `dateTime('created_at', 6)->nullable()` | created at (UTC) |

Unique: Primary key only.
FKs: None.
CHECK: None in create migration.

## 64. sessions

Laravel database session driver.

Create migration: `2026_10_27_000104_create_sessions_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `string('id', 255)->primary()` | Session identifier |
| user_id | `unsignedBigInteger('user_id')->nullable()->index()` | Optional authenticated user ID; Laravel-compatible logical reference |
| ip_address | `string('ip_address', 45)->nullable()` | ip address |
| user_agent | `text('user_agent')->nullable()` | user agent |
| payload | `longText('payload')` | Encoded Laravel session payload |
| last_activity | `integer('last_activity')->index()` | Unix time |

Unique: Primary key only.
FKs: None.
CHECK: None in create migration.

## 65. cache

Laravel database cache driver.

Create migration: `2026_10_27_000105_create_cache_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| key | `string('key', 255)->primary()` | Cache key |
| value | `mediumText('value')` | Serialized cached value |
| expiration | `integer('expiration')` | Unix expiry time |

Unique: Primary key only.
FKs: None.
CHECK: None in create migration.

## 66. cache_locks

Laravel database cache locks.

Create migration: `2026_10_27_000106_create_cache_locks_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| key | `string('key', 255)->primary()` | Lock key |
| owner | `string('owner', 255)` | owner |
| expiration | `integer('expiration')` | Unix expiry time |

Unique: Primary key only.
FKs: None.
CHECK: None in create migration.

## 67. jobs

Laravel database queue driver.

Create migration: `2026_10_27_000107_create_jobs_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| queue | `string('queue')->index()` | Queue name |
| payload | `longText('payload')` | Serialized job |
| attempts | `unsignedTinyInteger('attempts')` | Delivery attempt count |
| reserved_at | `unsignedInteger('reserved_at')->nullable()` | Unix reservation time |
| available_at | `unsignedInteger('available_at')` | available at |
| created_at | `unsignedInteger('created_at')` | created at |

Unique: Primary key only.
FKs: None.
CHECK: None in create migration.

## 68. job_batches

Laravel batch queue metadata.

Create migration: `2026_10_27_000108_create_job_batches_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `string('id')->primary()` | Batch ID |
| name | `string('name', 255)` | name |
| total_jobs | `integer('total_jobs')` | Batch size |
| pending_jobs | `integer('pending_jobs')` | Pending count |
| failed_jobs | `integer('failed_jobs')` | Failure count |
| failed_job_ids | `longText('failed_job_ids')` | Framework-managed serialization |
| options | `mediumText('options')->nullable()` | Framework-managed batch options |
| cancelled_at | `integer('cancelled_at')->nullable()` | Unix cancellation time |
| created_at | `integer('created_at')` | Unix creation time |
| finished_at | `integer('finished_at')->nullable()` | Unix completion time |

Unique: Primary key only.
FKs: None.
CHECK: None in create migration.

## 69. failed_jobs

Laravel failed queue delivery storage.

Create migration: `2026_10_27_000109_create_failed_jobs_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| uuid | `string('uuid', 255)` | uuid |
| connection | `text('connection')` | connection |
| queue | `text('queue')` | queue |
| payload | `longText('payload')` | Serialized failed job |
| exception | `longText('exception')` | Exception details; restrict access |
| failed_at | `timestamp('failed_at')->useCurrent()` | Failure timestamp |

Unique: uuid.
FKs: None.
CHECK: None in create migration.

## 70. audit_log_units

Normalized historical academic scope for audit evidence, retained after referenced association deletion.

Create migration: `2026_10_27_010001_create_audit_log_units_table.php`

| Column | Laravel definition | Meaning |
|---|---|---|
| id | `id()` | Primary key |
| audit_log_id | `unsignedBigInteger('audit_log_id')` | Audit event |
| academic_unit_id | `unsignedBigInteger('academic_unit_id')` | Recorded unit/ancestor at event time |

Unique: audit_log_id + academic_unit_id.
FKs: audit_log_id → audit_logs.id; academic_unit_id → academic_units.id.
CHECK: None in create migration.

## Batch 6 additive direct-grant relations
- user_permission_grants: one user/permission pair, validated scope_mode and granting actor; user and permission unique together.
- permission_grant_units: normalized grant-to-academic-unit membership, unique pair; no copied unit names or role attributes.
One new migration creates these two tables; original 71 migrations are unchanged.
