<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AccessControl;
use App\Services\ExaminationAccess;
use App\Services\QuestionBank;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class QuestionBankController extends Controller
{
    public function __construct(private ExaminationAccess $access, private QuestionBank $bank) {}

    public function types(Request $r)
    {
        app(AccessControl::class)->require($r->user(), 'question_bank.view');

        return ApiResponse::success(DB::table('question_types')->orderBy('id')->get(['id', 'code', 'name']));
    }

    public function categories(Request $r)
    {
        return $this->listing($r, 'question_categories');
    }

    public function index(Request $r)
    {
        return $this->listing($r, 'questions');
    }

    private function listing(Request $r, string $table)
    {
        $d = Input::page($r, $table === 'questions' ? ['course_id', 'status'] : ['course_id']);
        $q = $this->access->query($r->user(), 'question_bank.view', $table);
        if (isset($d['course_id'])) {
            $table === 'questions' ? $q->whereIn('question_category_id', DB::table('question_categories')->where('course_id', $d['course_id'])->select('id')) : $q->where('course_id', $d['course_id']);
        }
        if (isset($d['status']) && $table === 'questions') {
            $q->where('status', $d['status']);
        }
        $p = $q->orderBy('id')->paginate($d['per_page'] ?? 20);
        $records = $p->getCollection();
        $ids = $records->pluck('id')->all();
        $manage = $this->capabilityIds($r, 'question_bank.manage', $table, $ids);
        $keys = $table === 'questions' ? $this->capabilityIds($r, 'question_bank.keys', $table, $ids) : [];
        $latest = $table === 'questions' ? DB::table('question_versions')->whereIn('question_id', $ids)
            ->whereRaw('version_no = (SELECT MAX(latest.version_no) FROM question_versions AS latest WHERE latest.question_id = question_versions.question_id)')
            ->get()->keyBy('question_id') : collect();
        $units = $table === 'questions' ? DB::table('question_categories')->join('courses', 'courses.id', '=', 'question_categories.course_id')
            ->whereIn('question_categories.id', $records->pluck('question_category_id'))->pluck('courses.academic_unit_id', 'question_categories.id')->all() : [];
        $access = app(AccessControl::class);
        $global = $access->global($r->user(), 'question_bank.manage');
        $unitIds = $access->unitIds($r->user(), 'question_bank.manage');
        $items = $records->map(function ($v) use ($r, $table, $manage, $keys, $latest, $units, $global, $unitIds) {
            $a = (array) $v;
            $allowed = in_array($v->id, $manage, true);
            $a['capabilities'] = ['update' => $allowed];
            if ($table === 'questions') {
                $editable = $allowed && ($global || $v->author_id === $r->user()->id || in_array((int) ($units[$v->question_category_id] ?? 0), $unitIds, true));
                $a['latest_version_no'] = (int) ($latest->get($v->id)?->version_no ?? 0);
                $a['latest_prompt'] = mb_substr((string) ($latest->get($v->id)?->prompt ?? ''), 0, 240);
                $a['capabilities'] = ['revise' => $editable && $v->status === 'active', 'archive' => $editable && $v->status === 'active', 'keys' => in_array($v->id, $keys, true)];
            }

            return $a;
        })->all();

        return ApiResponse::paginated($p, $items);
    }

    private function capabilityIds(Request $r, string $permission, string $table, array $ids): array
    {
        if (! app(AccessControl::class)->has($r->user(), $permission)) {
            return [];
        }

        return $this->access->query($r->user(), $permission, $table)->whereIn('id', $ids)->pluck('id')->all();
    }

    public function categoryStore(Request $r)
    {
        return ApiResponse::success($this->bank->category($r->user(), $r->all()), status: 201);
    }

    public function categoryUpdate(Request $r, int $id)
    {
        return ApiResponse::success($this->bank->category($r->user(), $r->all(), $id));
    }

    public function store(Request $r)
    {
        return ApiResponse::success($this->bank->revise($r->user(), $r->all()), status: 201);
    }

    public function revise(Request $r, int $id)
    {
        return ApiResponse::success($this->bank->revise($r->user(), $r->all(), $id), status: 201);
    }

    public function show(Request $r, int $id)
    {
        $q = $this->access->question($r->user(), 'question_bank.view', $id);

        return ApiResponse::success(['question' => (array) $q, 'versions' => DB::table('question_versions')->where('question_id', $id)->orderBy('version_no')->get(['id', 'version_no', 'question_type_id', 'created_at'])]);
    }

    public function version(Request $r, int $id, int $version)
    {
        return $this->readVersion($r, $id, $version, false);
    }

    public function keys(Request $r, int $id, int $version)
    {
        return $this->readVersion($r, $id, $version, true);
    }

    private function readVersion(Request $r, int $id, int $version, bool $keys)
    {
        $this->access->question($r->user(), $keys ? 'question_bank.keys' : 'question_bank.view', $id);
        abort_unless(DB::table('question_versions')->where('id', $version)->where('question_id', $id)->exists(), 404);

        return ApiResponse::success($this->bank->version($version, $keys));
    }

    public function archive(Request $r, int $id)
    {
        Input::data($r->all(), []);
        $this->bank->archive($r->user(), $id);

        return ApiResponse::success(null, 'Question archived; existing paper references retained.');
    }
}
