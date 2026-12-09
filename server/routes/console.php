<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Persist deadline closure even when students disconnect. Request-time checks remain authoritative.
Schedule::command('exam:expire-attempts --limit=1000')->everyMinute()->withoutOverlapping(10);

Schedule::command('exam:dispatch-reminders')->everyMinute()->withoutOverlapping(10);

// Evidence of scheduler invocation only, not proof that every scheduled task succeeded.
Schedule::call(fn () => Cache::put('operations:scheduler:last_run', now('UTC')->toISOString(), 180))->name('operations.scheduler-heartbeat')->everyMinute();
