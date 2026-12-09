<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AutomaticGrading;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class GradeObjectiveAttempts extends Command
{
    protected $signature = 'exam:grade-objective-attempts {--limit=100 : Maximum legacy closed attempts to grade}';

    protected $description = 'Fill missing objective grades on closed attempts; preserve all existing grade revisions.';

    public function handle(AutomaticGrading $engine): int
    {
        $limit = $this->option('limit');
        if (! ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 1000) {
            $this->error('--limit must be 1 through 1000.');

            return self::INVALID;
        }
        $ids = DB::table('examination_attempts as a')->whereIn('a.status', ['submitted', 'auto_submitted'])->whereNotNull('a.submitted_at')->whereExists(function ($q) {
            $q->selectRaw('1')->from('attempt_questions as aq')->join('examination_questions as pq', 'pq.id', '=', 'aq.examination_question_id')->join('question_versions as qv', 'qv.id', '=', 'pq.question_version_id')->join('question_types as qt', 'qt.id', '=', 'qv.question_type_id')
                ->whereColumn('aq.examination_attempt_id', 'a.id')->where(function ($types) {
                    $types->whereIn('qt.code', ['mcq', 'true_false'])->orWhere(fn ($m) => $m->where('qt.code', 'matching')->whereExists(fn ($s) => $s->selectRaw('1')->from('question_matching_settings as ms')->whereColumn('ms.question_version_id', 'qv.id')->whereIn('ms.grading_method', ['exact_pairs', 'per_pair'])));
                })
                ->whereNotExists(fn ($g) => $g->selectRaw('1')->from('responses as r')->join('grade_revisions as gr', 'gr.response_id', '=', 'r.id')->whereColumn('r.attempt_question_id', 'aq.id'));
        })->orderBy('a.id')->limit((int) $limit)->pluck('a.id');
        $created = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $r = $engine->system($id);
                $created += $r['created_grades'];
            } catch (\Throwable $e) {
                report($e);
                $failed++;
                $this->error('Attempt '.$id.' failed; inspect the protected application log.');
            }
        }
        $this->info('Checked '.$ids->count().'; created grades '.$created.'; failed '.$failed.'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
