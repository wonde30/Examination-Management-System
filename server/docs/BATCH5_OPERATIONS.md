# Batch 5 grading and publication operations

The Batch 4 scheduler still closes disconnected attempts. Its exam:expire-attempts command now grades supported objective responses atomically with closure. Student manual submission does the same. No additional queue worker or new cron entry is needed for this synchronous engine. Keep the existing scheduler active; inspect docs/BATCH4_OPERATIONS.md.

## Normal processing sequence

1. Students submit or reach their server deadline. Objective grades are created; existing grade revisions are preserved.
2. An authorized instructor loads the closed script and grades short-answer, essay and manual matching questions. Use existing university-approved marking rules.
3. Correct a mark through the reasoned correction endpoint and expected latest revision; never update grade_revisions directly.
4. Calculate the result from all exact latest grades. Review the derived totals, pinned scale, weighting and source_grades_current flag.
5. Submit the draft. Another authorized user who neither calculated nor supplied a selected manual grade reviews it.
6. An authorized publication officer publishes the approved version explicitly. A submitted attempt alone does not expose scores to students.
7. If a correction is necessary, append grade history and calculate/review a replacement. Revoke the existing publication immediately when policy requires, or keep the old snapshot visible until replacement is ready. The application supplies both explicit workflows without choosing an institutional policy for you.

## Legacy closed attempts

To fill missing objective grades on pre-Batch-5 closed attempts from a trusted terminal:

```bash
php artisan exam:grade-objective-attempts --limit=100
```

The command accepts 1–1000 attempts per invocation. It selects terminal attempts with a missing supported objective grade; in-progress/voided attempts and already graded objective work are excluded. It does not replace manual overrides, mark written answers, calculate results or publish anything. Failures are reported, roll back that attempt and yield a nonzero command exit; inspect protected logs before retrying. No public route triggers the unrestricted system/CLI service.

The scoped POST automatic API provides the same missing-grade behavior for one authorized attempt. Repeated runs are safe. Legacy malformed snapshots/keys/answer graphs are refused; do not bypass errors by changing historical grade references or rebuilding the database.

## Integrity and operational boundary

All grade/result writes hold the attempt lock and use current locking reads for revision checks, including under an earlier MySQL REPEATABLE READ snapshot. Student save/submit/expiry continue using that same attempt-row protocol. Each response's grade history and each result version's exact input references remain immutable through the API. A calculation/version-state precondition stops stale clients from silently superseding newer work.

Grading an unanswered closed question can create an empty response identity, which is audited. It does not add answer text/choices or rewrite any existing save revision. Publication/revocation adds or updates only its proper workflow record. The install/seeder itself never grades, closes, calculates or publishes historical data.

Maintain backups and protected logs separately from source-update backups. No production deployment, backup/restore exercise, actual official mark scheme or throughput capacity is certified. The existing package requirements remain PHP 8.4+, BCMath and the other documented extensions, MySQL 8.4 and Composer's unchanged lockfile. SQLite is unsupported. No new environment key or migration is introduced.
