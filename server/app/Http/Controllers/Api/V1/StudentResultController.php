<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ResultMath;
use App\Services\StudentExaminationAccess;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StudentResultController extends Controller
{
    private function query(Request $r): Builder
    {
        app(StudentExaminationAccess::class)->require($r->user(), 'student_results.view');

        return DB::table('results')->join('examination_attempts as a', 'a.id', '=', 'results.examination_attempt_id')->join('examination_eligibilities as eligibility', 'eligibility.id', '=', 'a.examination_eligibility_id')->join('course_enrollments as enrollment', 'enrollment.id', '=', 'eligibility.course_enrollment_id')->join('result_versions as v', 'v.result_id', '=', 'results.id')->join('result_publications as p', 'p.result_version_id', '=', 'v.id')->join('examination_revisions as revision', 'revision.id', '=', 'a.examination_revision_id')->join('examinations as examination', 'examination.id', '=', 'revision.examination_id')->where('enrollment.student_id', $r->user()->id)->where('eligibility.status', 'eligible')->whereIn('a.status', ['submitted', 'auto_submitted'])->where('v.status', 'published')->whereNull('p.revoked_at');
    }

    /** One publication-integrity query and one batched result calculation for the whole page (AUD-06). */
    private function present(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        $active = DB::table('result_publications')
            ->join('result_versions', 'result_versions.id', '=', 'result_publications.result_version_id')
            ->whereIn('result_versions.result_id', $rows->pluck('result_id'))
            ->where('result_versions.status', 'published')
            ->whereNull('revoked_at')
            ->selectRaw('result_versions.result_id, COUNT(*) AS total')
            ->groupBy('result_versions.result_id')
            ->pluck('total', 'result_id');
        if ($rows->contains(fn ($row) => (int) $active->get($row->result_id, 0) !== 1)) {
            abort(409, 'Ambiguous legacy publications require review.');
        }
        $math = app(ResultMath::class)->forVersions($rows->pluck('version_id')->all(), false);

        return $rows->map(function ($row) use ($math) {
            $m = $math[$row->version_id];
            unset($m['source_grades_current']);

            return ['id' => $row->result_id, 'version_no' => $row->version_no, 'examination_code' => $row->examination_code, 'title' => $row->title, 'attempt_no' => $row->attempt_no, ...$m, 'published_at' => CarbonImmutable::parse($row->published_at, 'UTC')->toISOString()];
        })->all();
    }

    private function columns(): array
    {
        return ['results.id as result_id', 'a.id as attempt_id', 'a.attempt_no', 'v.id as version_id', 'v.version_no', 'revision.title', 'examination.code as examination_code', 'p.published_at'];
    }

    public function index(Request $r)
    {
        $q = $this->query($r);
        $d = Input::page($r);
        $p = $q->orderByDesc('p.published_at')->orderByDesc('results.id')->select($this->columns())->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $this->present($p->getCollection()));
    }

    public function show(Request $r, int $id)
    {
        $rows = $this->query($r)->where('results.id', $id)->select($this->columns())->get();
        if ($rows->isEmpty()) {
            abort(404);
        }if ($rows->count() !== 1) {
            abort(409, 'Ambiguous legacy publications require review.');
        }

        return ApiResponse::success($this->present($rows)[0]);
    }
}
