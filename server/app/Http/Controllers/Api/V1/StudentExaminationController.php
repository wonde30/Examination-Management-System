<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AttemptPresenter;
use App\Services\ExaminationAttempts;
use App\Services\StudentExaminationAccess;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StudentExaminationController extends Controller
{
    public function __construct(private StudentExaminationAccess $access, private ExaminationAttempts $attempts, private AttemptPresenter $presenter) {}

    public function schedules(Request $r)
    {
        $this->access->require($r->user(), 'delivery.view');
        $d = Input::page($r);
        $latest = DB::table('examination_revisions as newer')->selectRaw('MAX(newer.revision_no)')->whereColumn('newer.examination_id', 'examinations.id');
        $q = DB::table('examinations')->join('examination_revisions as revision', 'revision.examination_id', '=', 'examinations.id')->join('examination_eligibilities as eligibility', 'eligibility.examination_id', '=', 'examinations.id')->join('course_enrollments as enrollment', 'enrollment.id', '=', 'eligibility.course_enrollment_id')
            ->where('enrollment.student_id', $r->user()->id)->where('eligibility.status', 'eligible')->where('enrollment.status', 'active')->whereIn('revision.status', ['scheduled', 'published'])->where('revision.revision_no', '=', $latest);
        $p = $q->orderBy('revision.starts_at')->orderBy('examinations.id')->select(['examinations.id', 'examinations.code', 'revision.title', 'revision.starts_at', 'revision.ends_at', 'revision.duration_seconds', 'revision.attempt_limit', 'revision.status', 'eligibility.id as eligibility_id'])->paginate($d['per_page'] ?? 20);
        $stats = DB::table('examination_attempts')->whereIn('examination_eligibility_id', $p->getCollection()->pluck('eligibility_id'))
            ->selectRaw("examination_eligibility_id, COUNT(*) AS attempt_count, MIN(CASE WHEN status = 'in_progress' THEN id END) AS active_attempt_id")
            ->groupBy('examination_eligibility_id')->get()->keyBy('examination_eligibility_id');
        $now = CarbonImmutable::now('UTC');
        $items = $p->getCollection()->map(function ($x) use ($now, $stats) {
            $count = (int) ($stats->get($x->eligibility_id)?->attempt_count ?? 0);
            $active = $stats->get($x->eligibility_id)?->active_attempt_id;

            return ['id' => $x->id, 'code' => $x->code, 'title' => $x->title, 'status' => $x->status, 'starts_at' => CarbonImmutable::parse($x->starts_at, 'UTC')->toISOString(), 'ends_at' => CarbonImmutable::parse($x->ends_at, 'UTC')->toISOString(), 'duration_seconds' => $x->duration_seconds, 'attempt_limit' => $x->attempt_limit, 'attempt_count' => $count, 'active_attempt_id' => $active === null ? null : (int) $active, 'window_state' => $now < CarbonImmutable::parse($x->starts_at, 'UTC') ? 'upcoming' : ($now >= CarbonImmutable::parse($x->ends_at, 'UTC') ? 'closed' : 'open')];
        })->all();

        return ApiResponse::paginated($p, $items);
    }

    public function index(Request $r)
    {
        $this->access->require($r->user(), 'delivery.view');
        $d = Input::page($r);
        $p = $this->access->attempts($r->user())->orderByDesc('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $this->presenter->receipts($p->getCollection()));
    }

    public function start(Request $r, int $id)
    {
        return ApiResponse::success($this->attempts->start($r->user(), $id, $r->all()));
    }

    public function show(Request $r, int $id)
    {
        return ApiResponse::success($this->attempts->read($r->user(), $id));
    }

    public function save(Request $r, int $id)
    {
        return ApiResponse::success($this->attempts->save($r->user(), $id, $r->all()));
    }

    public function submit(Request $r, int $id)
    {
        return ApiResponse::success($this->attempts->submit($r->user(), $id, $r->all()));
    }
}
