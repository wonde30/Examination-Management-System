> Historical Batch 4 checkpoint. In the combined Batch 5 backend, closing an attempt also creates missing supported objective grades. See BATCH5_API.md for grading/results and the meaning of empty grading response aggregates. Students still cannot see unpublished scores.

# Batch 4 deadline operations

## Local development

Use the same existing Laravel server/database. Keep the API running in one terminal:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

In another terminal, from the SAME server directory:

```bash
php artisan schedule:work
```

The scheduled command is exam:expire-attempts --limit=1000 every minute, protected by Laravel's withoutOverlapping cache lock. Inspect registration:

```bash
php artisan schedule:list
```

Manual invocation:

```bash
php artisan exam:expire-attempts --limit=1000
```

This really closes due in-progress attempts and audits them. It never grades, deletes answers, extends a deadline or reopens an attempt. --limit must be 1–10000; the command reports checked/auto-submitted/failed counts and exits nonzero on failures. Failed operations roll back and remain eligible for retry. Inspect the protected application log on failure. Do not expose console/log access through a public route.

## Production scheduler

Use an absolute path to the deployed server's artisan and the PHP 8.4+ executable. Typical Linux crontab entry, with actual paths replacing these examples:

```cron
* * * * * cd /absolute/path/to/server && /absolute/path/to/php artisan schedule:run >> /private/path/scheduler.log 2>&1
```

On Windows, use Task Scheduler to run the selected PHP executable with `artisan schedule:run` every minute and set **Start in** to the actual server directory. These are configuration instructions; no scheduler was installed on the user's computer. Avoid leaving a local terminal as an unattended production scheduler.

On multiple application nodes use a shared, reliable configured cache and one designated scheduler or an equivalent single scheduling policy. withoutOverlapping is a cache lock, not a substitute for correct infrastructure. The attempt service independently locks/rechecks each row, making overlapping/manual expiry calls idempotent.

## Timing and persistence

Keep PHP/application/database timezones UTC and synchronize server clocks through the deployment operating system. Use Africa/Addis_Ababa or Africa/Nairobi only for display. Client clocks do not decide answer acceptance. A one-minute scheduling delay affects how quickly an idle row's terminal status is persisted, not whether a late request can save.

A live attempt closes at min(stored deadline, pinned revision end), with a defensive lower bound of its start for inconsistent imported records. New starts already store the correctly capped deadline. Expiry stores submitted_at as that effective deadline and preserves the last committed responses. It works without an authenticated browser and records a system audit actor for the CLI path. Per-request paths also enforce expiry and can record their authenticated actor.

The command handles a bounded oldest-deadline batch. Monitor backlog/failures and run it more frequently or adjust the documented bound where measured deployment demand requires it. No concurrent-exam capacity or latency SLA is certified by the functional/concurrency checks.

## Deployment boundary

Do not roll back source while live attempts are using it without a reviewed maintenance/recovery plan. Preserve the application key and database. Keep backups separate from source-update backups. Start/answer endpoints are not enabled safely by copying a UI alone: verify cookie/CSRF origins, permissions, MySQL connectivity, clock configuration and scheduler operation using synthetic accounts before real examinations.

No queue worker is required for this synchronous deadline command. There is no in-memory timer job that must survive for each attempt. No new .env setting or database migration is introduced. No real deployment, clock-sync configuration, backup/restore drill or user-PC scheduler setup was performed in the verification environment.
