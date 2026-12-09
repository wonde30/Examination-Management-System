<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\GradeDecimal as Decimal;
use Illuminate\Support\Facades\DB;

final class AutomaticGrading
{
    public function __construct(private GradeBook $book, private GradingAccess $access, private AttemptPresenter $presenter, private AttemptAnswers $answers) {}

    public function run(User $u, int $id): array
    {
        return $this->access->run($u, 'grading.auto', $id, fn ($actor, $a) => $this->forAttempt($a, $actor));
    }

    /** Internal lifecycle call: caller holds attempt row lock and transaction; no public permission bypass route. */
    public function forAttempt(object $a, ?User $actor = null): array
    {
        $this->access->closed($a);
        $created = 0;
        $existing = 0;
        $manual = 0;
        $snapshot = $this->book->snapshot($a);
        foreach ($snapshot as $aq) {
            $q = $this->book->question($a, $aq->id);
            $method = $q->type === 'matching' ? DB::table('question_matching_settings')->where('question_version_id', $q->version_id)->value('grading_method') : null;
            if (in_array($q->type, ['short_answer', 'essay'], true) || ($q->type === 'matching' && $method === 'manual')) {
                $manual++;

                continue;
            }
            app(QuestionBank::class)->assertComplete($q->version_id);
            $r = $this->book->response($a, $aq->id);
            if ($this->book->latest($r->id)) {
                $existing++;

                continue;
            }
            foreach (['response_choices' => 'mcq', 'response_booleans' => 'true_false', 'response_matches' => 'matching', 'response_texts' => 'text'] as $table => $type) {
                if ($type !== $q->type && DB::table($table)->where('response_id', $r->id)->exists()) {
                    abort(409, 'A legacy response contains incompatible typed records.');
                }
            }
            $answer = $this->answers->normalize($q->version_id, $q->type, $this->presenter->answer($r->id, $q->type));
            $score = '0.0000';
            if ($q->type === 'mcq') {
                $keys = DB::table('question_choice_keys')->whereIn('question_option_id', DB::table('question_options')->where('question_version_id', $q->version_id)->select('id'))->orderBy('question_option_id')->pluck('question_option_id')->all();
                if ($keys === $answer) {
                    $score = $q->max_mark;
                }
            } elseif ($q->type === 'true_false') {
                $key = (bool) DB::table('question_boolean_keys')->where('question_version_id', $q->version_id)->value('correct_answer');
                if ($answer !== null && $answer === $key) {
                    $score = $q->max_mark;
                }
            } elseif ($q->type === 'matching') {
                $keys = DB::table('matching_keys')->whereIn('left_item_id', DB::table('matching_left_items')->where('question_version_id', $q->version_id)->select('id'))->pluck('right_item_id', 'left_item_id')->all();
                $correct = 0;
                foreach ($answer as $pair) {
                    if (($keys[$pair['left_item_id']] ?? null) === $pair['right_item_id']) {
                        $correct++;
                    }
                }
                if ($method === 'exact_pairs') {
                    $score = $correct === count($keys) && count($answer) === count($keys) ? $q->max_mark : '0.0000';
                } elseif ($method === 'per_pair') {
                    $score = Decimal::round(bcdiv(bcmul($q->max_mark, (string) $correct, 16), (string) count($keys), 16), 4);
                } else {
                    abort(409, 'Unsupported matching grading rule.');
                }
            } else {
                abort(409, 'Unsupported objective question type.');
            }
            $this->book->append($a, $r, $score, 'automatic', $actor);
            $created++;
        }

        return ['attempt_id' => $a->id, 'created_grades' => $created, 'existing_grades_preserved' => $existing, 'manual_questions' => $manual];
    }

    public function system(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $a = DB::table('examination_attempts')->where('id', $id)->lockForUpdate()->firstOrFail();

            return $this->forAttempt($a);
        }, 3);
    }
}
