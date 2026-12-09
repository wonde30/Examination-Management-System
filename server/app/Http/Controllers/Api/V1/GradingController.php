<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AccessControl;
use App\Services\AttemptPresenter;
use App\Services\AutomaticGrading;
use App\Services\GradeBook;
use App\Services\GradingAccess;
use App\Services\GradingWorkspace;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GradingController extends Controller
{
    public function __construct(private GradingAccess $access, private GradeBook $book) {}

    public function show(Request $r, int $id)
    {
        $a = $this->access->attempt($r->user(), 'grading.view', $id);
        $this->access->closed($a);
        $d = app(AttemptPresenter::class)->live($a);
        
        // Batch load responses and grades to eliminate N+1 queries
        $attemptQuestionIds = array_column($d['questions'], 'attempt_question_id');
        $responses = DB::table('responses')
            ->whereIn('attempt_question_id', $attemptQuestionIds)
            ->get()
            ->keyBy('attempt_question_id');
        
        $responseIds = $responses->pluck('id')->all();
        $grades = DB::table('grade_revisions')
            ->whereIn('response_id', $responseIds)
            ->orderByDesc('revision_no')
            ->get()
            ->groupBy('response_id')
            ->map->first();

        // One pinned-identity load for the whole script instead of four queries per question (AUD-05).
        $identities = $this->book->questions($a, $attemptQuestionIds);
        foreach ($d['questions'] as &$item) {
            $q = $identities[$item['attempt_question_id']];
            $response = $responses->get($q->attempt_question_id);
            $grade = $response ? $grades->get($response->id) : null;
            $item['question_id'] = $q->question_id;
            $item['question_version_id'] = $q->version_id;
            $item['response_id'] = $response?->id;
            $item['latest_grade'] = $grade ? (array) $grade : null;
            $item['expected_grade_revision'] = $grade?->revision_no ?? 0;
            $item['grading_mode'] = in_array($q->type, ['short_answer', 'essay'], true) ? 'manual' : ($q->type === 'matching' ? ($q->grading_method ?? 'automatic') : 'automatic');
        }unset($item);

        $hints = app(GradingWorkspace::class)->scriptHints($r->user(), $a, $d['questions']);
        $d['capabilities'] = $hints['capabilities'];
        foreach ($d['questions'] as &$question) {
            $question['capabilities'] = ['keys' => in_array($question['question_id'], $hints['key_question_ids'], true)];
        }unset($question);

        return ApiResponse::success($d);
    }

    public function automatic(Request $r, int $id)
    {
        app(AccessControl::class)->require($r->user(), 'grading.auto');
        Input::data($r->all(), []);

        return ApiResponse::success(app(AutomaticGrading::class)->run($r->user(), $id));
    }

    public function manual(Request $r, int $id)
    {
        return ApiResponse::success($this->book->manual($r->user(), $id, $r->all()), status: 201);
    }

    public function correction(Request $r, int $id)
    {
        return ApiResponse::success($this->book->manual($r->user(), $id, $r->all(), true), status: 201);
    }

    public function history(Request $r, int $id, int $question)
    {
        $a = $this->access->attempt($r->user(), 'grading.view', $id);
        $this->access->closed($a);
        $this->book->question($a, $question);
        $d = Input::page($r);
        $response = DB::table('responses')->where('attempt_question_id', $question)->value('id');
        $p = DB::table('grade_revisions')->where('response_id', $response)->orderByDesc('revision_no')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }
}