<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\GradeDecimal as Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ResultMath
{
    public function forVersion(int $id): array
    {
        return $this->forVersions([$id])[$id];
    }

    /**
     * Constant query count for any number of result versions (AUD-06).
     * Each version runs the same validation and arithmetic as forVersion().
     *
     * @param  array<int, int>  $ids
     * @param  bool  $checkCurrent  Student projections never expose source_grades_current, so they skip that read.
     * @return array<int, array<string, mixed>>
     */
    public function forVersions(array $ids, bool $checkCurrent = true): array
    {
        $ids = array_values(array_unique($ids));
        if (! $ids) {
            return [];
        }
        $meta = DB::table('result_versions as v')
            ->join('results as r', 'r.id', '=', 'v.result_id')
            ->join('examination_attempts as a', 'a.id', '=', 'r.examination_attempt_id')
            ->join('examination_revisions as paper', 'paper.id', '=', 'a.examination_revision_id')
            ->whereIn('v.id', $ids)
            ->get(['v.id as version_id', 'r.id as result_id', 'a.id as attempt_id', 'paper.id as paper_id', 'paper.weight_percent', 'paper.rounding_places', 'paper.grading_scale_id'])
            ->keyBy('version_id');
        if ($meta->count() !== count($ids)) {
            abort(404);
        }
        $rows = DB::table('result_version_grades as input')
            ->join('grade_revisions as grade', 'grade.id', '=', 'input.grade_revision_id')
            ->join('responses as response', 'response.id', '=', 'grade.response_id')
            ->join('attempt_questions as aq', 'aq.id', '=', 'response.attempt_question_id')
            ->join('examination_questions as pq', 'pq.id', '=', 'aq.examination_question_id')
            ->whereIn('input.result_version_id', $ids)
            ->get(['input.result_version_id', 'grade.id', 'grade.revision_no', 'grade.response_id', 'grade.score', 'aq.id as aq_id', 'aq.examination_attempt_id', 'pq.id as paper_question_id', 'pq.examination_revision_id', 'pq.max_mark'])
            ->groupBy('result_version_id');
        $expected = DB::table('examination_questions')
            ->whereIn('examination_revision_id', $meta->pluck('paper_id')->unique())
            ->orderBy('id')
            ->get(['id', 'examination_revision_id'])
            ->groupBy('examination_revision_id')
            ->map(fn (Collection $group) => $group->pluck('id')->all());
        $responseIds = $checkCurrent ? $rows->flatten()->pluck('response_id')->unique()->values()->all() : [];
        $latest = $responseIds
            ? DB::table('grade_revisions')->whereIn('response_id', $responseIds)->selectRaw('response_id, MAX(revision_no) AS revision_no')->groupBy('response_id')->pluck('revision_no', 'response_id')
            : ($checkCurrent ? collect() : null);
        $scaleIds = $meta->pluck('grading_scale_id')->filter()->unique()->values()->all();
        $bands = $scaleIds
            ? DB::table('grading_bands')->whereIn('grading_scale_id', $scaleIds)->orderBy('lower_percent')->get()->groupBy('grading_scale_id')
            : collect();

        $out = [];
        foreach ($meta as $versionId => $m) {
            $out[$versionId] = $this->compute($m, $rows->get($versionId, collect()), $expected->get($m->paper_id, []), $latest, $bands->get($m->grading_scale_id, collect()));
        }

        return $out;
    }

    private function compute(object $m, Collection $rows, array $expected, ?Collection $latestGrades, Collection $bands): array
    {
        $actual = $rows->pluck('paper_question_id')->all();
        sort($actual);
        if (! $expected || $actual !== $expected || $rows->pluck('aq_id')->unique()->count() !== $rows->count()) {
            abort(409, 'The result inputs must cover the exact attempt paper once.');
        }
        $raw = '0.0000';
        $possible = '0.0000';
        $current = true;
        foreach ($rows as $g) {
            if ($g->examination_attempt_id !== $m->attempt_id || $g->examination_revision_id !== $m->paper_id || bccomp($g->score, '0', 4) < 0 || bccomp($g->score, $g->max_mark, 4) > 0) {
                abort(409, 'Invalid result input relationship or score.');
            }
            $raw = bcadd($raw, $g->score, 4);
            $possible = bcadd($possible, $g->max_mark, 4);
            if ($latestGrades !== null && (int) $latestGrades->get($g->response_id) !== (int) $g->revision_no) {
                $current = false;
            }
        }
        if (bccomp($possible, '0', 4) <= 0) {
            abort(409, 'A result needs a positive maximum.');
        }
        $percent = bcdiv(bcmul($raw, '100', 24), $possible, 20);
        $weighted = bcdiv(bcmul($raw, $m->weight_percent, 24), $possible, 20);
        $label = null;
        if ($m->grading_scale_id !== null) {
            $last = '0';
            $matches = [];
            foreach ($bands as $b) {
                if (bccomp($b->lower_percent, $last, 4) !== 0 || bccomp($b->upper_percent, $b->lower_percent, 4) <= 0) {
                    abort(409, 'Invalid grading scale coverage.');
                }$last = $b->upper_percent;
                $numerator = bcmul($raw, '100', 8);
                $lower = bcmul($possible, $b->lower_percent, 8);
                $upper = bcmul($possible, $b->upper_percent, 8);
                if (bccomp($numerator, $lower, 8) >= 0 && (bccomp($numerator, $upper, 8) < 0 || (bccomp($b->upper_percent, '100', 4) === 0 && bccomp($numerator, $upper, 8) === 0))) {
                    $matches[] = $b->label;
                }
            }
            if (bccomp($last, '100', 4) !== 0 || count($matches) !== 1) {
                abort(409, 'Grade scale must cover the exact result percentage once.');
            }$label = $matches[0];
        }

        return ['raw_score' => $raw, 'total_possible' => $possible, 'percentage' => Decimal::round($percent, $m->rounding_places), 'percentage_unrounded' => $percent, 'weight_percent' => $m->weight_percent, 'weighted_score' => Decimal::round($weighted, $m->rounding_places), 'rounding_places' => $m->rounding_places, 'grade_label' => $label, 'source_grades_current' => $current];
    }

    public function staff(int $id): array
    {
        $v = DB::table('result_versions')->where('id', $id)->firstOrFail();
        $r = DB::table('results')->where('id', $v->result_id)->firstOrFail();
        $publication = DB::table('result_publications')->where('result_version_id', $id)->first();

        return ['id' => $v->id, 'result_id' => $r->id, 'attempt_id' => $r->examination_attempt_id, 'version_no' => $v->version_no, 'status' => $v->status, 'calculated_by' => $v->calculated_by, 'calculated_at' => $v->calculated_at, ...$this->forVersion($id), 'publication' => $publication ? ['id' => $publication->id, 'published_at' => $publication->published_at, 'revoked_at' => $publication->revoked_at] : null];
    }
}
