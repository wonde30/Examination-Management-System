> Historical Batch 1 checkpoint. For current Batch 2 routes, access and updates, read BATCH2_API.md, BATCH2_ACCESS.md and the current schema dictionary.

# Artisan scaffolding reference — do not run over the supplied files

The runnable project already contains every file. These commands document how to generate equivalent empty scaffolds manually; stubs still need the supplied implementations. Match the exact migration filenames/order from the dictionary to avoid timestamp collisions and FK ordering errors.

```bash
php artisan make:migration create_users_table --create=users
php artisan make:migration create_roles_table --create=roles
php artisan make:migration create_permissions_table --create=permissions
php artisan make:migration create_permission_role_table --create=permission_role
php artisan make:migration create_role_user_table --create=role_user
php artisan make:migration create_academic_unit_types_table --create=academic_unit_types
php artisan make:migration create_academic_units_table --create=academic_units
php artisan make:migration create_user_unit_scopes_table --create=user_unit_scopes
php artisan make:migration create_programs_table --create=programs
php artisan make:migration create_academic_years_table --create=academic_years
php artisan make:migration create_semesters_table --create=semesters
php artisan make:migration create_courses_table --create=courses
php artisan make:migration create_program_courses_table --create=program_courses
php artisan make:migration create_sections_table --create=sections
php artisan make:migration create_student_profiles_table --create=student_profiles
php artisan make:migration create_instructor_profiles_table --create=instructor_profiles
php artisan make:migration create_student_program_enrollments_table --create=student_program_enrollments
php artisan make:migration create_section_memberships_table --create=section_memberships
php artisan make:migration create_course_offerings_table --create=course_offerings
php artisan make:migration create_course_enrollments_table --create=course_enrollments
php artisan make:migration create_instructor_assignments_table --create=instructor_assignments
php artisan make:migration create_question_categories_table --create=question_categories
php artisan make:migration create_question_types_table --create=question_types
php artisan make:migration create_questions_table --create=questions
php artisan make:migration create_question_versions_table --create=question_versions
php artisan make:migration create_question_options_table --create=question_options
php artisan make:migration create_question_choice_settings_table --create=question_choice_settings
php artisan make:migration create_question_choice_keys_table --create=question_choice_keys
php artisan make:migration create_question_boolean_keys_table --create=question_boolean_keys
php artisan make:migration create_question_matching_settings_table --create=question_matching_settings
php artisan make:migration create_matching_left_items_table --create=matching_left_items
php artisan make:migration create_matching_right_items_table --create=matching_right_items
php artisan make:migration create_matching_keys_table --create=matching_keys
php artisan make:migration create_grading_scales_table --create=grading_scales
php artisan make:migration create_grading_bands_table --create=grading_bands
php artisan make:migration create_examination_types_table --create=examination_types
php artisan make:migration create_examinations_table --create=examinations
php artisan make:migration create_examination_revisions_table --create=examination_revisions
php artisan make:migration create_examination_questions_table --create=examination_questions
php artisan make:migration create_examination_reviews_table --create=examination_reviews
php artisan make:migration create_examination_eligibilities_table --create=examination_eligibilities
php artisan make:migration create_examination_attempts_table --create=examination_attempts
php artisan make:migration create_attempt_questions_table --create=attempt_questions
php artisan make:migration create_responses_table --create=responses
php artisan make:migration create_response_texts_table --create=response_texts
php artisan make:migration create_response_booleans_table --create=response_booleans
php artisan make:migration create_response_choices_table --create=response_choices
php artisan make:migration create_response_matches_table --create=response_matches
php artisan make:migration create_grade_revisions_table --create=grade_revisions
php artisan make:migration create_results_table --create=results
php artisan make:migration create_result_versions_table --create=result_versions
php artisan make:migration create_result_version_grades_table --create=result_version_grades
php artisan make:migration create_result_reviews_table --create=result_reviews
php artisan make:migration create_result_publications_table --create=result_publications
php artisan make:migration create_announcements_table --create=announcements
php artisan make:migration create_announcement_roles_table --create=announcement_roles
php artisan make:migration create_announcement_units_table --create=announcement_units
php artisan make:migration create_announcement_courses_table --create=announcement_courses
php artisan make:migration create_user_notifications_table --create=user_notifications
php artisan make:migration create_audit_logs_table --create=audit_logs
php artisan make:migration create_system_settings_table --create=system_settings
php artisan make:migration create_backup_runs_table --create=backup_runs
php artisan make:migration create_password_reset_tokens_table --create=password_reset_tokens
php artisan make:migration create_sessions_table --create=sessions
php artisan make:migration create_cache_table --create=cache
php artisan make:migration create_cache_locks_table --create=cache_locks
php artisan make:migration create_jobs_table --create=jobs
php artisan make:migration create_job_batches_table --create=job_batches
php artisan make:migration create_failed_jobs_table --create=failed_jobs
php artisan make:model AcademicUnit
php artisan make:model AcademicUnitType
php artisan make:model AcademicYear
php artisan make:model Announcement
php artisan make:model AnnouncementCourse
php artisan make:model AnnouncementRole
php artisan make:model AnnouncementUnit
php artisan make:model AttemptQuestion
php artisan make:model AuditLog
php artisan make:model BackupRun
php artisan make:model Course
php artisan make:model CourseEnrollment
php artisan make:model CourseOffering
php artisan make:model Examination
php artisan make:model ExaminationAttempt
php artisan make:model ExaminationEligibility
php artisan make:model ExaminationQuestion
php artisan make:model ExaminationReview
php artisan make:model ExaminationRevision
php artisan make:model ExaminationType
php artisan make:model GradeRevision
php artisan make:model GradingBand
php artisan make:model GradingScale
php artisan make:model InstructorAssignment
php artisan make:model InstructorProfile
php artisan make:model MatchingKey
php artisan make:model MatchingLeftItem
php artisan make:model MatchingRightItem
php artisan make:model Permission
php artisan make:model PermissionRole
php artisan make:model Program
php artisan make:model ProgramCourse
php artisan make:model Question
php artisan make:model QuestionBooleanKey
php artisan make:model QuestionCategory
php artisan make:model QuestionChoiceKey
php artisan make:model QuestionChoiceSetting
php artisan make:model QuestionMatchingSetting
php artisan make:model QuestionOption
php artisan make:model QuestionType
php artisan make:model QuestionVersion
php artisan make:model Response
php artisan make:model ResponseBoolean
php artisan make:model ResponseChoice
php artisan make:model ResponseMatch
php artisan make:model ResponseText
php artisan make:model Result
php artisan make:model ResultPublication
php artisan make:model ResultReview
php artisan make:model ResultVersion
php artisan make:model ResultVersionGrade
php artisan make:model Role
php artisan make:model RoleAssignment
php artisan make:model Section
php artisan make:model SectionMembership
php artisan make:model Semester
php artisan make:model StudentProfile
php artisan make:model StudentProgramEnrollment
php artisan make:model SystemSetting
php artisan make:model User
php artisan make:model UserNotification
php artisan make:model UserUnitScope
php artisan make:seeder ExaminationReferenceSeeder
php artisan make:middleware RequestContext
php artisan make:request ListQueryRequest
php artisan make:controller HealthController
php artisan make:command CreateAdministrator
php artisan make:command VerifyFoundation
```
