<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\GradingAccess;
use App\Services\GradingWorkspace;
use App\Services\ResultMath;
use App\Services\ResultWorkflow;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResultController extends Controller
{
    public function __construct(private GradingAccess $access, private ResultMath $math, private ResultWorkflow $workflow) {}

    public function versions(Request $r, int $id)
    {
        $this->access->attempt($r->user(), 'results.view', $id);
        $d = Input::page($r);
        $result = DB::table('results')->where('examination_attempt_id', $id)->value('id');
        $p = DB::table('result_versions')->where('result_id', $result)->orderByDesc('version_no')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function show(Request $r, int $id)
    {
        $this->access->versionAttempt($r->user(), 'results.view', $id);

        $detail = $this->math->staff($id);

        return ApiResponse::success([...$detail, ...app(GradingWorkspace::class)->versionHints($r->user(), $detail)]);
    }

    public function reviews(Request $r, int $id)
    {
        $this->access->versionAttempt($r->user(), 'results.view', $id);
        $d = Input::page($r);
        $p = DB::table('result_reviews')->where('result_version_id', $id)->orderBy('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function calculate(Request $r, int $id)
    {
        return ApiResponse::success($this->workflow->calculate($r->user(), $id, $r->all()));
    }

    public function submit(Request $r, int $id)
    {
        return $this->act($r, $id, 'submit');
    }

    public function review(Request $r, int $id)
    {
        return $this->act($r, $id, 'review');
    }

    public function publish(Request $r, int $id)
    {
        return $this->act($r, $id, 'publish');
    }

    public function revoke(Request $r, int $id)
    {
        return $this->act($r, $id, 'revoke');
    }

    private function act(Request $r, int $id, string $action)
    {
        return ApiResponse::success($this->workflow->transition($r->user(), $id, $action, $r->all()));
    }
}
