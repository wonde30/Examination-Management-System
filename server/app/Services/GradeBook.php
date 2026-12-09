<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ExaminationAttempt;
use App\Models\User;
use App\Support\AuthoringInput as Input;
use App\Support\GradeDecimal as Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GradeBook
{
    public function __construct(private GradingAccess $access, private AuditService $audit) {}

    public function question(object $a, int $id): object
    {
        $aq = DB::table('attempt_questions')->where('id', $id)->where('examination_attempt_id', $a->id)->firstOrFail();
        $paper = DB::table('examination_questions')->where('id', $aq->examination_question_id)->firstOrFail();
        if ($paper->examination_revision_id !== $a->examination_revision_id) {
            abort(409, 'Inconsistent attempt snapshot.');
        }
        $v = DB::table('question_versions')->where('id', $paper->question_version_id)->firstOrFail();
        $type = DB::table('question_types')->where('id', $v->question_type_id)->value('code');

        return (object) ['attempt_question_id' => $id, 'version_id' => $v->id, 'question_id' => $v->question_id, 'type' => $type, 'max_mark' => $paper->max_mark];
    }

    /**
     * Batch form of question() for read-only listings (grading script).
     * The same pinned-snapshot checks run, in a fixed number of queries.
     *
     * @param  array<int, int>  $ids
     * @return array<int, object>
     */
    public function questions(object $a, array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $rows = DB::table('attempt_questions')->whereIn('id', $ids)->where('examination_attempt_id', $a->id)->get()->keyBy('id');
        if ($rows->count() !== count(array_unique($ids))) {
            abort(404);
        }
        $papers = DB::table('examination_questions')->whereIn('id', $rows->pluck('examination_question_id'))->get()->keyBy('id');
        $versions = DB::table('question_versions')->whereIn('id', $papers->pluck('question_version_id'))->get()->keyBy('id');
        $types = DB::table('question_types')->whereIn('id', $versions->pluck('question_type_id'))->pluck('code', 'id');
        $matching = DB::table('question_matching_settings')->whereIn('question_version_id', $versions->pluck('id'))->pluck('grading_method', 'question_version_id');
        $out = [];
        foreach (array_unique($ids) as $id) {
            $paper = $papers->get($rows[$id]->examination_question_id);
            if (! $paper || $paper->examination_revision_id !== $a->examination_revision_id) {
                abort(409, 'Inconsistent attempt snapshot.');
            }
            $v = $versions->get($paper->question_version_id);
            if (! $v) {
                abort(404);
            }
            $out[$id] = (object) ['attempt_question_id' => $id, 'version_id' => $v->id, 'question_id' => $v->question_id, 'type' => $types->get($v->question_type_id), 'max_mark' => $paper->max_mark, 'grading_method' => $matching->get($v->id)];
        }

        return $out;
    }

    public function response(object $a, int $aq): object
    {
        $r = DB::table('responses')->where('attempt_question_id', $aq)->lockForUpdate()->first();
        if (! $r) {
            // A grade requires a normalized response identity, including for an unanswered closed question.
            $id = DB::table('responses')->insertGetId(['attempt_question_id' => $aq, 'save_revision' => 1, 'saved_at' => now('UTC')]);
            $this->audit->record('grading.unanswered_response_materialized', ExaminationAttempt::query()->findOrFail($a->id), null, [], ['response_id' => $id, 'attempt_question_id' => $aq]);
            $r = DB::table('responses')->where('id', $id)->firstOrFail();
        }

        return $r;
    }

    public function latest(int $response): ?object
    {
        return DB::table('grade_revisions')->where('response_id', $response)->orderByDesc('revision_no')->lockForUpdate()->first();
    }

    public function append(object $a, object $response, string $score, string $method, ?User $actor, ?string $feedback = null, ?string $reason = null): object
    {
        $old = $this->latest($response->id);
        if (($old?->revision_no ?? 0) >= 4294967295) {
            abort(409, 'Grade revision limit reached.');
        }$revision = 1 + ($old?->revision_no ?? 0);
        $id = DB::table('grade_revisions')->insertGetId(['response_id' => $response->id, 'revision_no' => $revision, 'score' => Decimal::four($score), 'method' => $method, 'graded_by' => $method === 'automatic' ? null : $actor?->id, 'feedback' => $feedback, 'graded_at' => now('UTC')]);
        $this->audit->record('grading.revision_created', ExaminationAttempt::query()->findOrFail($a->id), $actor, [], ['response_id' => $response->id, 'grade_revision_id' => $id, 'revision_no' => $revision, 'method' => $method], $reason ? ['reason' => $reason] : []);

        return DB::table('grade_revisions')->where('id', $id)->firstOrFail();
    }

    public function manual(User $u, int $attempt, array $d, bool $correction = false): array
    {
        $permission = $correction ? 'grading.override' : 'grading.manual';
        app(AccessControl::class)->require($u, $permission);
        $rules = ['attempt_question_id' => 'required|integer|min:1', 'expected_grade_revision' => 'required|integer|min:0|max:4294967294', 'score' => 'required|numeric|decimal:0,4|min:0|max:99999999.9999', 'feedback' => 'nullable|string|max:10000'];
        if ($correction) {
            $rules['reason'] = 'required|string|max:3000';
        }
        $d = Input::data($d, $rules);

        return $this->access->run($u, $permission, $attempt, function ($actor, $a) use ($d, $correction) {
            $q = $this->question($a, (int) $d['attempt_question_id']);
            if (! $correction) {
                $manual = in_array($q->type, ['short_answer', 'essay'], true) || ($q->type === 'matching' && DB::table('question_matching_settings')->where('question_version_id', $q->version_id)->value('grading_method') === 'manual');
                if (! $manual) {
                    Input::fail('attempt_question_id', 'Use objective grading or the separately authorized correction endpoint.');
                }
            }
            if (bccomp((string) $d['score'], $q->max_mark, 4) > 0) {
                Input::fail('score', 'Score must not exceed this paper question maximum.');
            }
            $response = $this->response($a, $q->attempt_question_id);
            $latest = $this->latest($response->id);
            $number = $latest?->revision_no ?? 0;
            if ($number !== (int) $d['expected_grade_revision']) {
                abort(409, 'A newer grade exists. Reload before correcting.');
            }
            if ($correction && ! $latest) {
                Input::fail('expected_grade_revision', 'A correction requires an existing grade.');
            }
            if (! $correction && $latest) {
                abort(409, 'Use the reasoned correction endpoint to change an existing grade.');
            }
            $grade = $this->append($a, $response, (string) $d['score'], 'manual', $actor, $d['feedback'] ?? null, $d['reason'] ?? null);

            return ['id' => $grade->id, 'attempt_question_id' => $q->attempt_question_id, 'revision_no' => $grade->revision_no, 'score' => $grade->score, 'method' => $grade->method, 'graded_at' => $grade->graded_at];
        });
    }

    public function snapshot(object $a): Collection
    {
        $paperIds = DB::table('examination_questions')->where('examination_revision_id', $a->examination_revision_id)->orderBy('position')->pluck('id')->all();
        $aq = DB::table('attempt_questions')->where('examination_attempt_id', $a->id)->orderBy('position')->get();
        $seen = $aq->pluck('examination_question_id')->all();
        sort($paperIds);
        sort($seen);
        if (! $paperIds || $paperIds !== $seen) {
            abort(409, 'The attempt snapshot must cover the exact paper.');
        }

        return $aq;
    }

    /** Requires the attempt row lock. Check complete one-to-one question/response/grade coverage. */
    public function inputs(object $a): array
    {
        $aq = $this->snapshot($a);
        $inputs = [];
        foreach ($aq as $item) {
            $q = $this->question($a, $item->id);
            $r = DB::table('responses')->where('attempt_question_id', $item->id)->lockForUpdate()->first();
            $g = $r ? $this->latest($r->id) : null;
            if (! $g) {
                Input::fail('grades', 'Every paper question needs a grade before calculation.');
            }if (bccomp($g->score, '0', 4) < 0 || bccomp($g->score, $q->max_mark, 4) > 0) {
                Input::fail('grades', 'A grade lies outside its pinned question maximum.');
            }$inputs[] = $g->id;
        }
        sort($inputs);

        return $inputs;
    }
}
