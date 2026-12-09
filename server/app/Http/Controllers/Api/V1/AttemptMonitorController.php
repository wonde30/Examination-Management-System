<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExaminationAttempt;
use App\Services\AccessControl;
use App\Services\AttemptMonitoring;
use App\Services\AttemptPresenter;
use App\Services\AuditService;
use App\Services\ControlPlane;
use App\Services\ExaminationAccess;
use App\Services\ExaminationAttempts;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AttemptMonitorController extends Controller
{
    public function __construct(private AccessControl $access, private ExaminationAccess $examAccess, private AttemptPresenter $presenter) {}

    public function examinations(Request $r)
    {
        $d = Input::page($r);
        $p = $this->examAccess->query($r->user(), 'attempts.view', 'examinations')->orderBy('id')->paginate($d['per_page'] ?? 20);
        $latest = DB::table('examination_revisions')->whereIn('examination_id', $p->getCollection()->pluck('id'))
            ->whereRaw('revision_no = (SELECT MAX(v.revision_no) FROM examination_revisions AS v WHERE v.examination_id = examination_revisions.examination_id)')
            ->get(['examination_id', 'title', 'status', 'revision_no'])->keyBy('examination_id');
        $items = $p->getCollection()->map(fn ($e) => ['id' => $e->id, 'code' => $e->code, 'course_offering_id' => $e->course_offering_id, 'latest_revision' => $latest->get($e->id)])->all();

        return ApiResponse::paginated($p, $items);
    }

    public function index(Request $r, int $id)
    {
        $this->examAccess->exam($r->user(), 'attempts.view', $id);
        $d = Input::page($r);
        $p = DB::table('examination_attempts')->whereIn('examination_revision_id', DB::table('examination_revisions')->where('examination_id', $id)->select('id'))->orderByDesc('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, app(AttemptMonitoring::class)->records($r->user(), $p->getCollection()));
    }

    public function show(Request $r, int $id)
    {
        $this->access->require($r->user(), 'attempts.view');
        $a = DB::table('examination_attempts')->where('id', $id)->firstOrFail();
        $v = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->firstOrFail();
        $this->examAccess->exam($r->user(), 'attempts.view', $v->examination_id);

        return ApiResponse::success(app(AttemptMonitoring::class)->records($r->user(), collect([$a]))[0]);
    }

    public function void(Request $r, int $id)
    {
        $this->access->require($r->user(), 'attempts.void');
        $d = Input::request($r, ['reason' => 'required|string|max:3000']);
        $result = app(ControlPlane::class)->run($r->user(), 'attempts.void', function ($actor) use ($id, $d) {
            $initial = DB::table('examination_attempts')->where('id', $id)->firstOrFail();
            $v = DB::table('examination_revisions')->where('id', $initial->examination_revision_id)->firstOrFail();
            $this->examAccess->exam($actor, 'attempts.void', $v->examination_id);
            $a = DB::table('examination_attempts')->where('id', $id)->lockForUpdate()->firstOrFail();
            app(ExaminationAttempts::class)->expire($a, $actor);
            if ($a->status === 'auto_submitted') {
                return ['accepted' => false, 'reason' => 'deadline_elapsed', 'attempt' => $this->presenter->receipt($a)];
            }
            if ($a->status !== 'in_progress') {
                abort(409, 'Only an in-progress attempt can be voided here.');
            }
            if (app(ExaminationAttempts::class)->hasGrades($id)) {
                abort(409, 'A graded legacy attempt requires separate review.');
            }
            DB::table('examination_attempts')->where('id', $id)->update(['status' => 'voided']);
            $a->status = 'voided';
            app(AuditService::class)->record('attempts.voided', ExaminationAttempt::query()->findOrFail($id), $actor, [], ['status' => 'voided'], ['reason' => $d['reason']]);

            return ['accepted' => true, 'attempt' => $this->presenter->receipt($a)];
        });

        return ApiResponse::success($result);
    }
}
