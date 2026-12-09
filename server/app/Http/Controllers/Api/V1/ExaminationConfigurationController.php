<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExaminationType;
use App\Models\GradingScale;
use App\Models\SystemSetting;
use App\Services\AccessControl;
use App\Services\AuditService;
use App\Services\ControlPlane;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExaminationConfigurationController extends Controller
{
    public function __construct(private AccessControl $access, private ControlPlane $control, private AuditService $audit) {}

    private function view(Request $r): void
    {
        $this->access->require($r->user(), 'exam_configuration.view');
    }

    public function types(Request $r)
    {
        $this->view($r);
        $d = Input::page($r);
        $p = DB::table('examination_types')->orderBy('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function typeStore(Request $r)
    {
        return $this->saveType($r);
    }

    public function typeUpdate(Request $r, int $id)
    {
        return $this->saveType($r, $id);
    }

    private function saveType(Request $r, ?int $id = null)
    {
        $this->access->require($r->user(), 'exam_configuration.manage', true);
        $d = Input::request($r, ['code' => $id ? 'prohibited' : 'required|string|max:40|regex:/^[A-Za-z0-9_-]+$/', 'name' => 'required|string|max:120', 'is_active' => 'sometimes|boolean']);
        $v = $this->control->run($r->user(), 'exam_configuration.manage', function ($actor) use ($d, $id) {
            if ($id) {
                $old = DB::table('examination_types')->where('id', $id)->firstOrFail();
                DB::table('examination_types')->where('id', $id)->update($d);
            } else {
                $old = null;
                $id = DB::table('examination_types')->insertGetId($d);
            }
            $m = ExaminationType::query()->findOrFail($id);
            $this->audit->record('examination_types.saved', $m, $actor, $old ? (array) $old : [], $m->getAttributes());

            return $m->getAttributes();
        }, true);

        return ApiResponse::success($v, status: $id ? 200 : 201);
    }

    public function scales(Request $r)
    {
        $this->view($r);
        $d = Input::page($r);
        $p = DB::table('grading_scales')->orderBy('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function scale(Request $r, int $id)
    {
        $this->view($r);

        return ApiResponse::success(['scale' => DB::table('grading_scales')->where('id', $id)->firstOrFail(), 'bands' => DB::table('grading_bands')->where('grading_scale_id', $id)->orderBy('lower_percent')->get()]);
    }

    public function scaleStore(Request $r)
    {
        $this->access->require($r->user(), 'exam_configuration.manage', true);
        $d = Input::request($r, ['code' => 'required|string|max:40|regex:/^[A-Za-z0-9_-]+$/', 'name' => 'required|string|max:120', 'bands' => 'required|array|min:1|max:100', 'bands.*' => 'required|array:label,lower_percent,upper_percent', 'bands.*.label' => 'required|string|max:30|distinct', 'bands.*.lower_percent' => 'required|numeric|decimal:0,4|min:0|max:100', 'bands.*.upper_percent' => 'required|numeric|decimal:0,4|gt:0|max:100']);
        if (! array_is_list($d['bands'])) {
            Input::fail('bands', 'Provide an ordered band list from zero to 100 percent.');
        }
        $last = '0';
        foreach ($d['bands'] as $b) {
            if (bccomp((string) $b['lower_percent'], $last, 4) !== 0 || bccomp((string) $b['upper_percent'], (string) $b['lower_percent'], 4) <= 0) {
                Input::fail('bands', 'Bands must be contiguous, increasing and without overlap.');
            }$last = (string) $b['upper_percent'];
        }
        if (bccomp($last, '100', 4) !== 0) {
            Input::fail('bands', 'Bands must cover zero through 100 percent.');
        }
        $v = $this->control->run($r->user(), 'exam_configuration.manage', function ($actor) use ($d) {
            $version = 1 + (int) DB::table('grading_scales')->where('code', $d['code'])->max('version_no');
            $id = DB::table('grading_scales')->insertGetId(['code' => $d['code'], 'name' => $d['name'], 'version_no' => $version]);
            foreach ($d['bands'] as $b) {
                DB::table('grading_bands')->insert(['grading_scale_id' => $id, ...$b]);
            }
            $this->audit->record('grading_scales.version_created', GradingScale::query()->findOrFail($id), $actor, [], ['code' => $d['code'], 'version_no' => $version]);

            return ['id' => $id, 'code' => $d['code'], 'version_no' => $version];
        }, true);

        return ApiResponse::success($v, status: 201);
    }

    public function rules(Request $r)
    {
        $this->view($r);
        $v = DB::table('system_settings')->where('key', 'examination.rules')->first();

        return ApiResponse::success($v ? json_decode($v->value, true, flags: JSON_THROW_ON_ERROR) : null);
    }

    public function rulesUpdate(Request $r)
    {
        $this->access->require($r->user(), 'exam_configuration.manage', true);
        $d = Input::request($r, ['max_duration_seconds' => 'required|integer|min:1|max:86400', 'max_attempt_limit' => 'required|integer|min:1|max:100']);
        $v = $this->control->run($r->user(), 'exam_configuration.manage', function ($actor) use ($d) {
            DB::table('system_settings')->updateOrInsert(['key' => 'examination.rules'], ['value' => json_encode($d, JSON_THROW_ON_ERROR), 'updated_by' => $actor->id, 'updated_at' => now()]);
            $this->audit->record('examination_rules.saved', SystemSetting::query()->findOrFail('examination.rules'), $actor, [], $d);

            return $d;
        }, true);

        return ApiResponse::success($v);
    }
}
