<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\GradingWorkspace;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Illuminate\Http\Request;

final class GradingWorkspaceController extends Controller
{
    public function __construct(private GradingWorkspace $workspace) {}

    public function grading(Request $r)
    {
        return $this->listing($r, 'grading.view');
    }

    public function results(Request $r)
    {
        return $this->listing($r, 'results.view');
    }

    public function show(Request $r, int $id)
    {
        $a = $this->workspace->query($r->user(), 'results.view')->where('id', $id)->firstOrFail();

        return ApiResponse::success($this->workspace->records($r->user(), collect([$a]))[0]);
    }

    private function listing(Request $r, string $permission)
    {
        $d = Input::page($r);
        $p = $this->workspace->query($r->user(), $permission)->orderByDesc('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $this->workspace->records($r->user(), $p->getCollection()));
    }
}
