<?php

namespace App\Console\Commands;

use App\Services\NotificationDispatch;
use Illuminate\Console\Command;

final class DispatchExaminationReminders extends Command
{
    protected $signature = 'exam:dispatch-reminders';

    protected $description = 'Deduplicate in-app examination availability and active-deadline reminders.';

    public function handle(NotificationDispatch $d): int
    {
        $n = $d->reminders();
        $this->info('Processed '.$n.' recipient candidates; event keys prevent duplicate notifications.');

        return self::SUCCESS;
    }
}
