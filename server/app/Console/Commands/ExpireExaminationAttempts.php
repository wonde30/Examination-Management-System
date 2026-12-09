<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExaminationAttempts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExpireExaminationAttempts extends Command
{
    protected $signature = 'exam:expire-attempts {--limit=1000 : Maximum attempts checked per invocation}';

    protected $description = 'Auto-submit due attempts from their saved responses with existing objective grading from the last acknowledged answers.';

    public function handle(ExaminationAttempts $attempts): int
    {
        $value = $this->option('limit');
        if (! ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 10000) {
            $this->error('--limit must be between 1 and 10000.');

            return self::INVALID;
        }
        $ids = DB::table('examination_attempts')->join('examination_revisions', 'examination_revisions.id', '=', 'examination_attempts.examination_revision_id')->where('examination_attempts.status', 'in_progress')->where(fn ($q) => $q->where('deadline_at', '<=', now('UTC'))->orWhere('examination_revisions.ends_at', '<=', now('UTC')))->orderBy('deadline_at')->orderBy('examination_attempts.id')->limit((int) $value)->pluck('examination_attempts.id');
        $count = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                if ($attempts->expireOne($id)) {
                    $count++;
                }
            } catch (\Throwable $e) {
                report($e);
                $failed++;
                $this->error('Attempt '.$id.' failed; inspect the protected application log.');
            }
        }
        $this->info('Checked '.$ids->count().'; auto-submitted '.$count.'; failed '.$failed.'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
