<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AttemptPresenter
{
    public function receipt(object $a, ?object $revision = null, ?object $examination = null, ?int $questionCount = null, ?int $responseCount = null): array
    {
        $v = $revision ?? DB::table('examination_revisions')->where('id', $a->examination_revision_id)->firstOrFail();
        $e = $examination ?? DB::table('examinations')->where('id', $v->examination_id)->firstOrFail();
        $now = CarbonImmutable::now('UTC');
        $deadline = CarbonImmutable::parse($a->deadline_at, 'UTC')->min(CarbonImmutable::parse($v->ends_at, 'UTC'))->max(CarbonImmutable::parse($a->started_at, 'UTC'));

        return ['id' => $a->id, 'examination_id' => $e->id, 'examination_code' => $e->code, 'title' => $v->title, 'attempt_no' => $a->attempt_no, 'status' => $a->status, 'started_at' => $this->utc($a->started_at), 'deadline_at' => $deadline->toISOString(), 'submitted_at' => $a->submitted_at ? $this->utc($a->submitted_at) : null, 'server_now' => $now->toISOString(), 'remaining_seconds' => $a->status === 'in_progress' ? max(0, (int) ceil($now->diffInSeconds($deadline, false))) : 0, 'deadline_elapsed' => $a->status === 'in_progress' && $now >= $deadline, 'question_count' => $questionCount ?? DB::table('attempt_questions')->where('examination_attempt_id', $a->id)->count(), 'saved_response_count' => $responseCount ?? DB::table('responses')->whereIn('attempt_question_id', DB::table('attempt_questions')->where('examination_attempt_id', $a->id)->select('id'))->count()];
    }

    /** Constant query count per paginated list; identical receipt allowlist to individual reads. */
    public function receipts(Collection $attempts): array
    {
        if ($attempts->isEmpty()) {
            return [];
        }
        $ids = $attempts->pluck('id');
        $versions = DB::table('examination_revisions')->whereIn('id', $attempts->pluck('examination_revision_id'))->get()->keyBy('id');
        $exams = DB::table('examinations')->whereIn('id', $versions->pluck('examination_id'))->get()->keyBy('id');
        $questions = DB::table('attempt_questions')->whereIn('examination_attempt_id', $ids)->selectRaw('examination_attempt_id, COUNT(*) AS total')->groupBy('examination_attempt_id')->pluck('total', 'examination_attempt_id');
        $responses = DB::table('responses')->join('attempt_questions', 'attempt_questions.id', '=', 'responses.attempt_question_id')->whereIn('attempt_questions.examination_attempt_id', $ids)->selectRaw('attempt_questions.examination_attempt_id, COUNT(*) AS total')->groupBy('attempt_questions.examination_attempt_id')->pluck('total', 'attempt_questions.examination_attempt_id');

        return $attempts->map(function ($a) use ($versions, $exams, $questions, $responses) {
            $v = $versions->get($a->examination_revision_id);

            return $this->receipt($a, $v, $exams->get($v->examination_id), (int) $questions->get($a->id, 0), (int) $responses->get($a->id, 0));
        })->all();
    }

    public function live(object $a): array
    {
        $d = $this->receipt($a);
        $v = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->firstOrFail();
        $d['instructions'] = $v->instructions;

        // Batch-load all data needed for the question map in a fixed number of queries
        // regardless of question count. Fixes XVP-01 (N+1 per question on 30s sync cycle).
        $attemptQuestions = DB::table('attempt_questions')
            ->where('examination_attempt_id', $a->id)
            ->orderBy('position')
            ->get();

        if ($attemptQuestions->isEmpty()) {
            $d['questions'] = [];
            return $d;
        }

        // Batch 1: examination_questions rows
        $examQuestions = DB::table('examination_questions')
            ->whereIn('id', $attemptQuestions->pluck('examination_question_id'))
            ->get()
            ->keyBy('id');

        // Batch 2: question_versions rows
        $questionVersions = DB::table('question_versions')
            ->whereIn('id', $examQuestions->pluck('question_version_id'))
            ->get()
            ->keyBy('id');

        $versionIds = $questionVersions->pluck('id');

        // Batch 3: question type codes
        $questionTypes = DB::table('question_types')
            ->whereIn('id', $questionVersions->pluck('question_type_id'))
            ->pluck('code', 'id');

        // Batch 4: MCQ settings + options
        $choiceSettings = DB::table('question_choice_settings')
            ->whereIn('question_version_id', $versionIds)
            ->get()
            ->keyBy('question_version_id');

        $options = DB::table('question_options')
            ->whereIn('question_version_id', $versionIds)
            ->orderBy('position')
            ->get()
            ->groupBy('question_version_id');

        // Batch 5: matching settings + left/right items
        $matchingSettings = DB::table('question_matching_settings')
            ->whereIn('question_version_id', $versionIds)
            ->get()
            ->keyBy('question_version_id');

        $leftItems = DB::table('matching_left_items')
            ->whereIn('question_version_id', $versionIds)
            ->orderBy('position')
            ->get()
            ->groupBy('question_version_id');

        $rightItems = DB::table('matching_right_items')
            ->whereIn('question_version_id', $versionIds)
            ->orderBy('position')
            ->get()
            ->groupBy('question_version_id');

        // Batch 6: responses keyed by attempt_question_id
        $responses = DB::table('responses')
            ->whereIn('attempt_question_id', $attemptQuestions->pluck('id'))
            ->get()
            ->keyBy('attempt_question_id');

        $responseIds = $responses->pluck('id');

        // Batch 7: answer type rows — all in one query per answer type
        $responseChoices = $responseIds->isNotEmpty()
            ? DB::table('response_choices')
                ->whereIn('response_id', $responseIds)
                ->orderBy('question_option_id')
                ->get()
                ->groupBy('response_id')
            : collect();

        $responseBooleans = $responseIds->isNotEmpty()
            ? DB::table('response_booleans')
                ->whereIn('response_id', $responseIds)
                ->get()
                ->keyBy('response_id')
            : collect();

        $responseMatches = $responseIds->isNotEmpty()
            ? DB::table('response_matches')
                ->whereIn('response_id', $responseIds)
                ->orderBy('left_item_id')
                ->get()
                ->groupBy('response_id')
            : collect();

        $responseTexts = $responseIds->isNotEmpty()
            ? DB::table('response_texts')
                ->whereIn('response_id', $responseIds)
                ->get()
                ->keyBy('response_id')
            : collect();

        $d['questions'] = $attemptQuestions->map(function ($aq) use (
            $examQuestions, $questionVersions, $questionTypes,
            $choiceSettings, $options, $matchingSettings, $leftItems, $rightItems,
            $responses, $responseChoices, $responseBooleans, $responseMatches, $responseTexts
        ) {
            $paper = $examQuestions->get($aq->examination_question_id);
            $ver   = $questionVersions->get($paper->question_version_id);
            $type  = $questionTypes->get($ver->question_type_id);

            // Explicit student-only allowlist — no key, review, scale, author or bank metadata.
            $q = [
                'attempt_question_id' => $aq->id,
                'position'            => $aq->position,
                'type'                => $type,
                'prompt'              => $ver->prompt,
                'max_mark'            => $paper->max_mark,
            ];

            if ($type === 'mcq') {
                $setting = $choiceSettings->get($ver->id);
                $q['allow_multiple'] = (bool) ($setting?->allow_multiple ?? false);
                $q['options'] = ($options->get($ver->id) ?? collect())
                    ->map(fn ($o) => ['id' => $o->id, 'position' => $o->position, 'body' => $o->body])
                    ->values()
                    ->all();
            }

            if ($type === 'matching') {
                $setting = $matchingSettings->get($ver->id);
                $q['allow_right_reuse'] = (bool) ($setting?->allow_right_reuse ?? false);
                $q['left']  = ($leftItems->get($ver->id) ?? collect())
                    ->map(fn ($i) => ['id' => $i->id, 'position' => $i->position, 'body' => $i->body])
                    ->values()
                    ->all();
                $q['right'] = ($rightItems->get($ver->id) ?? collect())
                    ->map(fn ($i) => ['id' => $i->id, 'position' => $i->position, 'body' => $i->body])
                    ->values()
                    ->all();
            }

            $response = $responses->get($aq->id);
            $q['save_revision'] = $response?->save_revision ?? 0;
            $q['answer'] = $response ? $this->answerFromBatch(
                $response->id, $type,
                $responseChoices, $responseBooleans, $responseMatches, $responseTexts
            ) : null;

            return $q;
        })->all();

        return $d;
    }

    /**
     * Answer extraction from pre-loaded batch collections.
     * No additional queries; called from inside live().
     */
    private function answerFromBatch(
        int $responseId,
        string $type,
        $choices,
        $booleans,
        $matches,
        $texts
    ): mixed {
        return match ($type) {
            'mcq' => ($choices->get($responseId) ?? collect())
                ->pluck('question_option_id')
                ->values()
                ->all(),
            'true_false' => ($v = $booleans->get($responseId))
                ? (bool) $v->answer
                : null,
            'matching' => ($matches->get($responseId) ?? collect())
                ->map(fn ($x) => ['left_item_id' => $x->left_item_id, 'right_item_id' => $x->right_item_id])
                ->values()
                ->all(),
            'short_answer', 'essay' => ($texts->get($responseId))?->answer,
            default => null,
        };
    }

    public function answer(int $id, string $type): mixed
    {
        return match ($type) {
            'mcq' => DB::table('response_choices')->where('response_id', $id)->orderBy('question_option_id')->pluck('question_option_id')->all(),
            'true_false' => ($v = DB::table('response_booleans')->where('response_id', $id)->first()) ? (bool) $v->answer : null,
            'matching' => DB::table('response_matches')->where('response_id', $id)->orderBy('left_item_id')->get(['left_item_id', 'right_item_id'])->map(fn ($x) => (array) $x)->all(),
            'short_answer','essay' => DB::table('response_texts')->where('response_id', $id)->value('answer'),
            default => null,
        };
    }

    private function utc(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
