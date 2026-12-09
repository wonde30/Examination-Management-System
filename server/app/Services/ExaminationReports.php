<?php

namespace App\Services;

use App\Models\User;
use App\Support\AuthoringInput as Input;
use Illuminate\Support\Facades\DB;

final class ExaminationReports
{
    public function rows(User $u, int $exam, string $kind, int $limit = 2000): array
    {
        $permission = match ($kind) {
            'schedule','participation','history' => 'reports.view','answers' => 'reports.answers','results' => 'reports.results',default => abort(404)
        };
        app(ExaminationAccess::class)->exam($u, $permission, $exam);
        if ($kind === 'answers') {
            app(ExaminationAccess::class)->exam($u, 'grading.view', $exam);
        }
        if ($kind === 'results') {
            app(ExaminationAccess::class)->exam($u, 'results.view', $exam);
        }
        $revisions = DB::table('examination_revisions')->where('examination_id', $exam)->orderBy('revision_no')->get();
        $ids = $revisions->pluck('id')->all();
        $rows = [];
        if (in_array($kind, ['schedule', 'history'], true)) {
            foreach ($revisions as $v) {
                $rows[] = ['revision_no' => $v->revision_no, 'title' => $v->title, 'status' => $v->status, 'starts_at' => $v->starts_at, 'ends_at' => $v->ends_at, 'duration_seconds' => $v->duration_seconds, 'question_count' => DB::table('examination_questions')->where('examination_revision_id', $v->id)->count()];
            }
        } else {
            $attempts = DB::table('examination_attempts')->join('examination_eligibilities as er', 'er.id', '=', 'examination_attempts.examination_eligibility_id')->join('course_enrollments as ce', 'ce.id', '=', 'er.course_enrollment_id')->join('student_profiles as sp', 'sp.user_id', '=', 'ce.student_id')->whereIn('examination_revision_id', $ids)->orderBy('examination_attempts.id')->select('examination_attempts.*', 'sp.student_number')->limit($limit + 1)->get();
            foreach ($attempts as $a) {
                $student = $a->student_number;
                if ($kind === 'participation') {
                    $rows[] = ['attempt_id' => $a->id, 'student_number' => $student, 'attempt_no' => $a->attempt_no, 'status' => $a->status, 'started_at' => $a->started_at, 'deadline_at' => $a->deadline_at, 'submitted_at' => $a->submitted_at];
                } elseif ($kind === 'answers' && in_array($a->status, ['submitted', 'auto_submitted'], true)) {
                    foreach (DB::table('attempt_questions')->where('examination_attempt_id', $a->id)->orderBy('position')->get() as $aq) {
                        $q = app(GradeBook::class)->question($a, $aq->id);
                        $response = DB::table('responses')->where('attempt_question_id', $aq->id)->first();
                        $answer = $response ? app(AttemptPresenter::class)->answer($response->id, $q->type) : null;
                        $rows[] = ['attempt_id' => $a->id, 'student_number' => $student, 'position' => $aq->position, 'type' => $q->type, 'answer' => is_array($answer) ? json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : (is_bool($answer) ? ($answer ? 'true' : 'false') : $answer)];
                    }
                } elseif ($kind === 'results') {
                    $pub = DB::table('results as r')->join('result_versions as v', 'v.result_id', '=', 'r.id')->join('result_publications as p', 'p.result_version_id', '=', 'v.id')->where('r.examination_attempt_id', $a->id)->where('v.status', 'published')->whereNull('p.revoked_at')->get(['v.id', 'v.version_no', 'p.published_at']);
                    if ($pub->count() > 1) {
                        abort(409, 'Ambiguous publications.');
                    }
                    foreach ($pub as $p) {
                        $totals = app(ResultMath::class)->forVersion($p->id);
                        unset($totals['source_grades_current']);
                        $rows[] = ['attempt_id' => $a->id, 'student_number' => $student, 'attempt_no' => $a->attempt_no, 'version_no' => $p->version_no, ...$totals, 'published_at' => $p->published_at];
                    }
                }
                if (count($rows) > $limit) {
                    Input::fail('report', 'Report exceeds the documented row limit; narrow the examination group.');
                }
            }
            if ($attempts->count() > $limit) {
                Input::fail('report', 'Report exceeds the documented attempt limit.');
            }
        }
        if (count($rows) > $limit) {
            Input::fail('report', 'The requested export format or report size is unsupported.');
        }

        return $rows;
    }
}
