<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ExaminationAccess;
use App\Services\ExaminationAuthoring;
use App\Services\ExaminationWorkspace;
use App\Services\QuestionBank;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExaminationController extends Controller
{
    public function __construct(private ExaminationAccess $access, private ExaminationAuthoring $authoring) {}

    public function index(Request $r)
    {
        $d = Input::data($r->query(), ['page' => 'sometimes|integer|min:1|max:100000', 'per_page' => 'sometimes|integer|min:1|max:100', 'course_id' => 'sometimes|integer|min:1', 'search' => 'sometimes|string|max:200']);
        $q = $this->access->query($r->user(), 'examinations.view', 'examinations');
        if (isset($d['course_id'])) {
            $q->whereIn('course_offering_id', DB::table('course_offerings')->where('course_id', $d['course_id'])->select('id'));
        }
        if (! empty($d['search'])) {
            $q->where(fn ($w) => $w->where('code', 'like', '%'.$d['search'].'%')->orWhereIn('id', DB::table('examination_revisions')->where('title', 'like', '%'.$d['search'].'%')->select('examination_id')));
        }
        $p = $q->orderBy('id')->paginate($d['per_page'] ?? 20);
        $ids = $p->getCollection()->pluck('id');
        $latest = DB::table('examination_revisions')->whereIn('examination_id', $ids)->whereRaw('revision_no = (SELECT MAX(v.revision_no) FROM examination_revisions AS v WHERE v.examination_id = examination_revisions.examination_id)')->get(['id', 'examination_id', 'revision_no', 'title', 'status', 'starts_at', 'ends_at'])->keyBy('examination_id');
        $items = $p->getCollection()->map(function ($e) use ($latest) {
            return [...(array) $e, 'latest_revision' => $latest->get($e->id)];
        })->all();

        return ApiResponse::paginated($p, $items);
    }

    public function store(Request $r)
    {
        $created = $this->authoring->create($r->user(), $r->all());
        $created['revision'] = app(ExaminationWorkspace::class)->revision($r->user(), $created['revision']);

        return ApiResponse::success($created, status: 201);
    }

    public function show(Request $r, int $id)
    {
        $e = $this->access->exam($r->user(), 'examinations.view', $id);

        return ApiResponse::success(['examination' => $e, 'context' => app(ExaminationWorkspace::class)->context($e->course_offering_id), 'revisions' => DB::table('examination_revisions')->where('examination_id', $id)->orderBy('revision_no')->get(['id', 'revision_no', 'title', 'status', 'starts_at', 'ends_at', 'updated_at'])]);
    }

    public function revision(Request $r, int $id)
    {
        $this->authoring->authorizedRevision($r->user(), 'examinations.view', $id);

        return ApiResponse::success(app(ExaminationWorkspace::class)->revision($r->user(), $this->authoring->revision($id)));
    }

    public function paperRead(Request $r, int $id)
    {
        $this->authoring->authorizedRevision($r->user(), 'examinations.paper', $id);
        $v = $this->authoring->revision($id);
        $v['questions'] = array_map(fn ($q) => ['paper_question' => (array) $q, 'content' => app(QuestionBank::class)->version($q->question_version_id, false)], $v['questions']);

        return ApiResponse::success($v);
    }

    public function update(Request $r, int $id)
    {
        return ApiResponse::success(app(ExaminationWorkspace::class)->revision($r->user(), $this->authoring->update($r->user(), $id, $r->all())));
    }

    public function paper(Request $r, int $id)
    {
        return ApiResponse::success(app(ExaminationWorkspace::class)->revision($r->user(), $this->authoring->paper($r->user(), $id, $r->all())));
    }

    public function clone(Request $r, int $id)
    {
        return ApiResponse::success(app(ExaminationWorkspace::class)->revision($r->user(), $this->authoring->clone($r->user(), $id, $r->all())), status: 201);
    }

    public function submit(Request $r, int $id)
    {
        return $this->act($r, $id, 'submit');
    }

    public function review(Request $r, int $id)
    {
        return $this->act($r, $id, 'review');
    }

    public function schedule(Request $r, int $id)
    {
        return $this->act($r, $id, 'schedule');
    }

    public function publish(Request $r, int $id)
    {
        return $this->act($r, $id, 'publish');
    }

    public function unpublish(Request $r, int $id)
    {
        return $this->act($r, $id, 'unpublish');
    }

    public function cancel(Request $r, int $id)
    {
        return $this->act($r, $id, 'cancel');
    }

    private function act(Request $r, int $id, string $action)
    {
        return ApiResponse::success(app(ExaminationWorkspace::class)->revision($r->user(), $this->authoring->transition($r->user(), $id, $action, $r->all())));
    }

    public function reviews(Request $r, int $id)
    {
        $this->authoring->authorizedRevision($r->user(), 'examinations.paper', $id);
        $d = Input::page($r);
        $p = DB::table('examination_reviews')->where('examination_revision_id', $id)->orderBy('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function eligibility(Request $r, int $id)
    {
        $this->access->exam($r->user(), 'eligibility.view', $id);
        $d = Input::page($r);
        $p = DB::table('examination_eligibilities')->where('examination_id', $id)->orderBy('id')->paginate($d['per_page'] ?? 20);

        $canManage = app(ExaminationWorkspace::class)->allowed($r->user(), 'eligibility.manage', $id);
        $attempted = DB::table('examination_attempts')->whereIn('examination_eligibility_id', $p->getCollection()->pluck('id'))->pluck('examination_eligibility_id')->all();
        // Frozen rows stay editable for authorized actors; ExaminationAuthoring enforces the 409 unless a
        // non-empty override_reason arrives with global examinations.manage authority.
        $items = $p->getCollection()->map(fn ($row) => [...(array) $row, 'frozen' => in_array($row->id, $attempted, true), 'can_update' => $canManage])->all();

        return ApiResponse::paginated($p, $items);
    }

    public function eligibilityStore(Request $r, int $id)
    {
        return ApiResponse::success($this->authoring->eligibility($r->user(), $id, $r->all()));
    }
}
