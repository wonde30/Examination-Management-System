<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Discovery and advisory UI capabilities. Every write still reauthorizes under its own lock. */
final class GradingWorkspace
{
    public function __construct(private AccessControl $acl, private ExaminationAccess $exams) {}

    public function query(User $actor, string $permission): Builder
    {
        $ids = $this->exams->query($actor, $permission, 'examinations')->select('id');

        return DB::table('examination_attempts')->whereIn('status', ['submitted', 'auto_submitted'])->whereNotNull('submitted_at')
            ->whereIn('examination_revision_id', DB::table('examination_revisions')->whereIn('examination_id', $ids)->select('id'));
    }

    public function allowed(User $actor, string $permission, array $examIds): array
    {
        return $this->acl->has($actor, $permission) ? $this->exams->query($actor, $permission, 'examinations')->whereIn('id', $examIds)->pluck('id')->all() : [];
    }

    public function records(User $actor, Collection $attempts): array
    {
        if ($attempts->isEmpty()) {
            return [];
        }
        $receipts = app(AttemptPresenter::class)->receipts($attempts);
        $examIds = array_column($receipts, 'examination_id');
        $allowed = [];
        foreach (['grading.view', 'results.view', 'results.calculate'] as $permission) {
            $allowed[$permission] = $this->allowed($actor, $permission, $examIds);
        }
        $identities = app(AttemptMonitoring::class)->identities($actor, $attempts);
        $graded = DB::table('grade_revisions')->join('responses', 'responses.id', '=', 'grade_revisions.response_id')->join('attempt_questions', 'attempt_questions.id', '=', 'responses.attempt_question_id')
            ->whereIn('attempt_questions.examination_attempt_id', $attempts->pluck('id'))->selectRaw('attempt_questions.examination_attempt_id, COUNT(DISTINCT responses.id) AS total')->groupBy('attempt_questions.examination_attempt_id')->pluck('total', 'examination_attempt_id');
        $versions = DB::table('results')->join('result_versions as v', 'v.result_id', '=', 'results.id')->whereIn('examination_attempt_id', $attempts->pluck('id'))
            ->whereRaw('v.version_no = (SELECT MAX(newer.version_no) FROM result_versions AS newer WHERE newer.result_id = results.id)')
            ->get(['results.examination_attempt_id', 'v.id', 'v.result_id', 'v.version_no', 'v.status'])->keyBy('examination_attempt_id');
        $publications = DB::table('results')->join('result_versions as v', 'v.result_id', '=', 'results.id')->join('result_publications as p', 'p.result_version_id', '=', 'v.id')
            ->whereIn('examination_attempt_id', $attempts->pluck('id'))->where('v.status', 'published')->whereNull('p.revoked_at')
            ->get(['results.examination_attempt_id', 'v.id as version_id', 'v.version_no'])->groupBy('examination_attempt_id');

        return $attempts->values()->map(function ($a, $i) use ($receipts, $allowed, $identities, $graded, $versions, $publications) {
            $row = $receipts[$i];
            $readScript = in_array($row['examination_id'], $allowed['grading.view'], true);
            $readResult = in_array($row['examination_id'], $allowed['results.view'], true);
            $row['student'] = $identities->get($a->examination_eligibility_id);
            $row['graded_question_count'] = $readScript ? (int) $graded->get($a->id, 0) : null;
            $row['latest_result'] = $readResult ? $versions->get($a->id) : null;
            // More than one active row is an integrity problem, never choose an arbitrary publication.
            $active = $publications->get($a->id, collect());
            $row['active_publication'] = $readResult && $active->count() === 1 ? $active->first() : null;
            $row['publication_ambiguous'] = $readResult && $active->count() > 1;
            $row['capabilities'] = ['view_script' => $readScript, 'view_results' => $readResult, 'calculate' => in_array($row['examination_id'], $allowed['results.calculate'], true)];

            return $row;
        })->all();
    }

    public function scriptHints(User $actor, object $a, array $questions): array
    {
        $exam = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->value('examination_id');
        $caps = [];
        foreach (['automatic' => 'grading.auto', 'manual' => 'grading.manual', 'correct' => 'grading.override', 'view_results' => 'results.view'] as $key => $permission) {
            $caps[$key] = in_array($exam, $this->allowed($actor, $permission, [$exam]), true);
        }
        $keys = $this->acl->has($actor, 'question_bank.keys') ? $this->exams->query($actor, 'question_bank.keys', 'questions')->whereIn('id', array_column($questions, 'question_id'))->pluck('id')->all() : [];

        return ['capabilities' => $caps, 'key_question_ids' => $keys];
    }

    public function versionHints(User $actor, array $detail): array
    {
        $attempt = DB::table('examination_attempts')->where('id', $detail['attempt_id'])->firstOrFail();
        $revision = DB::table('examination_revisions')->where('id', $attempt->examination_revision_id)->firstOrFail();
        $examination = DB::table('examinations')->where('id', $revision->examination_id)->firstOrFail();
        $exam = $revision->examination_id;
        $v = DB::table('result_versions')->where('id', $detail['id'])->firstOrFail();
        $latest = DB::table('result_versions')->where('result_id', $v->result_id)->orderByDesc('version_no')->value('id') === $v->id;
        $closed = in_array($attempt->status, ['submitted', 'auto_submitted'], true) && $attempt->submitted_at !== null;
        $current = $detail['source_grades_current'] && $closed && $latest;
        $has = fn (string $permission) => in_array($exam, $this->allowed($actor, $permission, [$exam]), true);
        $independent = app(ResultWorkflow::class)->independent($actor->id, $v);
        $approval = DB::table('result_reviews')->where('result_version_id', $v->id)->orderByDesc('id')->first();
        $approved = $approval && $approval->decision === 'approve' && app(ResultWorkflow::class)->independent($approval->reviewer_id, $v);
        $publication = $detail['publication'];

        return ['title' => $revision->title, 'examination_code' => $examination->code, 'attempt_no' => $attempt->attempt_no, 'is_latest' => $latest, 'review_independent' => $independent, 'capabilities' => [
            'view_script' => $has('grading.view'), 'calculate' => $closed && $has('results.calculate'),
            'submit' => $current && $v->status === 'draft' && $has('results.calculate'),
            'review' => $current && $v->status === 'in_review' && $independent && $has('results.review'),
            'publish' => $current && $v->status === 'approved' && $approved && $publication === null && $has('results.publish'),
            'revoke' => $closed && $v->status === 'published' && $publication !== null && $publication['revoked_at'] === null && $has('results.revoke'),
        ]];
    }
}
