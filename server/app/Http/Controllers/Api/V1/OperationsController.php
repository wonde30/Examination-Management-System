<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\DatabaseRecovery;
use App\Services\DirectPermissions;
use App\Services\ExaminationAccess;
use App\Services\ExaminationReports;
use App\Services\ReportExport;
use App\Services\StudentExaminationAccess;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class OperationsController extends Controller
{
    public function __construct(private AccessControl $access) {}

    public function reportOptions(Request $r)
    {
        $d = Input::page($r);
        $queries = [];
        foreach (['reports.view', 'reports.answers', 'reports.results'] as $permission) {
            if (! $this->access->has($r->user(), $permission)) {
                continue;
            }
            $query = app(ExaminationAccess::class)->query($r->user(), $permission, 'examinations');
            $extra = match ($permission) {
                'reports.answers' => 'grading.view', 'reports.results' => 'results.view', default => null
            };
            if ($extra !== null) {
                if (! $this->access->has($r->user(), $extra)) {
                    continue;
                }
                $query->whereIn('examinations.id', app(ExaminationAccess::class)->query($r->user(), $extra, 'examinations')->select('examinations.id'));
            }
            $queries[] = $query->select('examinations.id');
        }
        if (! collect(['reports.view', 'reports.answers', 'reports.results'])->contains(fn ($p) => $this->access->has($r->user(), $p))) {
            abort(403);
        }
        $q = DB::table('examinations')->where(function ($where) use ($queries) {
            $where->whereRaw('1 = 0');
            foreach ($queries as $scope) {
                $where->orWhereIn('id', $scope);
            }
        });
        $p = $q->orderByDesc('id')->select('id', 'code')->paginate($d['per_page'] ?? 100);

        return ApiResponse::paginated($p, $p->items());
    }

    public function dashboard(Request $r)
    {
        $u = $r->user();
        $this->access->require($u, 'dashboard.view');
        $data = ['generated_at' => now('UTC')->toISOString(), 'widgets' => []];
        if ($this->access->has($u, 'examinations.view')) {
            $data['widgets']['examinations'] = app(ExaminationAccess::class)->query($u, 'examinations.view', 'examinations')->count();
        }
        if ($this->access->has($u, 'attempts.view')) {
            $exam = app(ExaminationAccess::class)->query($u, 'attempts.view', 'examinations')->select('id');
            $rev = DB::table('examination_revisions')->whereIn('examination_id', $exam)->select('id');
            $data['widgets']['attempts_by_status'] = DB::table('examination_attempts')->whereIn('examination_revision_id', $rev)->selectRaw('status, COUNT(*) as total')->groupBy('status')->get();
        }
        if ($this->access->assignments($u, 'delivery.view')->contains('scope_mode', 'self')) {
            $data['widgets']['own_attempts_by_status'] = app(StudentExaminationAccess::class)->attempts($u)->selectRaw('status, COUNT(*) as total')->groupBy('status')->get();
        }
        if ($this->access->global($u, 'users.view')) {
            $data['widgets']['active_accounts'] = DB::table('users')->where('is_active', true)->count();
        }
        if ($this->access->has($u, 'notifications.view')) {
            $data['widgets']['unread_notifications'] = DB::table('user_notifications')->where('user_id', $u->id)->whereNull('read_at')->count();
        }

        return ApiResponse::success($data);
    }

    public function report(Request $r, int $id, string $kind)
    {
        $d = Input::page($r);
        $rows = app(ExaminationReports::class)->rows($r->user(), $id, $kind);
        $page = (int) ($d['page'] ?? 1);
        $per = (int) ($d['per_page'] ?? 20);
        $p = new LengthAwarePaginator(array_slice($rows, ($page - 1) * $per, $per), count($rows), $per, $page);

        return ApiResponse::paginated($p, $p->items());
    }

    public function export(Request $r, int $id, string $kind, string $format)
    {
        Input::data($r->query(), []);
        app(ExaminationAccess::class)->exam($r->user(), 'reports.export', $id);
        $rows = app(ExaminationReports::class)->rows($r->user(), $id, $kind, 1000);
        [$bytes,$mime] = app(ReportExport::class)->render($rows, $format, 'Wollo University - '.$kind.' report');

        return response($bytes)->header('Content-Type', $mime)->header('Content-Disposition', 'attachment; filename="examination-'.$id.'-'.$kind.'.'.$format.'"');
    }

    public function backups(Request $r)
    {
        $this->access->require($r->user(), 'backups.view', true);
        $d = Input::page($r);
        $p = DB::table('backup_runs')->orderByDesc('id')->select(['id', 'operation', 'source_backup_id', 'status', 'requested_by', 'started_at', 'completed_at'])->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function verification(Request $r, int $id)
    {
        return ApiResponse::success(app(DatabaseRecovery::class)->summary($r->user(), $id));
    }

    public function direct(Request $r, int $id)
    {
        $this->access->require($r->user(), 'access.view', true);
        $u = User::query()->findOrFail($id);

        return ApiResponse::success(app(DirectPermissions::class)->grants($u)->map(fn ($g) => ['id' => $g->id, 'permission_id' => $g->permission_id, 'code' => $g->code, 'scope_mode' => $g->scope_mode, 'unit_ids' => $g->userUnitScopes->pluck('academic_unit_id')->all(), 'expires_at' => $g->expires_at ? CarbonImmutable::parse($g->expires_at, 'UTC')->toISOString() : null]));
    }

    public function directSave(Request $r, int $id, int $permission)
    {
        return ApiResponse::success(app(DirectPermissions::class)->save($r->user(), $id, $permission, $r->all()));
    }

    public function directRemove(Request $r, int $id, int $permission)
    {
        return ApiResponse::success(app(DirectPermissions::class)->save($r->user(), $id, $permission, $r->all(), true));
    }
}
