<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicUnit;
use App\Models\Announcement;
use App\Models\CourseOffering;
use App\Services\AccessControl;
use App\Services\AnnouncementAudience;
use App\Services\AuditService;
use App\Services\ControlPlane;
use App\Services\ExaminationAccess;
use App\Services\NotificationDispatch;
use App\Support\ApiResponse;
use App\Support\AuthoringInput as Input;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CommunicationController extends Controller
{
    public function __construct(private AccessControl $access) {}

    public function options(Request $r)
    {
        $this->access->require($r->user(), 'announcements.manage');
        $u = $r->user();
        $units = $this->access->scope($u, 'announcements.manage', 'academic-units', AcademicUnit::query())->orderBy('id')->limit(200)->get(['id', 'code', 'name']);
        $offers = $this->access->scope($u, 'announcements.manage', 'course-offerings', CourseOffering::query())->with(['course', 'section'])->orderBy('id')->limit(200)->get()->map(fn ($o) => ['id' => $o->id, 'name' => $o->course->code.' / '.$o->section->code.' / semester '.$o->semester_id]);

        return ApiResponse::success(['roles' => DB::table('roles')->get(['id', 'code', 'name']), 'units' => $units, 'offerings' => $offers, 'option_limit' => 200]);
    }

    public function managed(Request $r)
    {
        $this->access->require($r->user(), 'announcements.manage');
        $d = Input::page($r);
        $q = DB::table('announcements');
        if (! $this->access->global($r->user(), 'announcements.manage')) {
            $q->where('created_by', $r->user()->id);
        }$p = $q->orderByDesc('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function notifications(Request $r)
    {
        $this->access->require($r->user(), 'notifications.view');
        $d = Input::page($r);
        $p = DB::table('user_notifications')->where('user_id', $r->user()->id)->orderByDesc('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function read(Request $r, int $id)
    {
        $this->access->require($r->user(), 'notifications.view');
        Input::data($r->all(), []);
        $n = DB::table('user_notifications')->where('user_id', $r->user()->id)->where('id', $id)->firstOrFail();
        if (! $n->read_at) {
            DB::table('user_notifications')->where('id', $id)->whereNull('read_at')->update(['read_at' => now('UTC')]);
        }

        return ApiResponse::success(['id' => $id, 'read' => true]);
    }

    public function announcements(Request $r)
    {
        $this->access->require($r->user(), 'notifications.view');
        $d = Input::page($r);
        // Audience SQL is evaluated per announcement; candidates are bounded by live publication state.
        $ids = [];
        foreach (DB::table('announcements')->whereNotNull('published_at')->where('published_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'))->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')->format('Y-m-d H:i:s.u')))->select('id')->cursor() as $a) {
            if (app(AnnouncementAudience::class)->visible($r->user(), $a->id)) {
                $ids[] = $a->id;
            }
        }
        $p = DB::table('announcements')->whereIn('id', $ids)->orderByDesc('id')->paginate($d['per_page'] ?? 20);

        return ApiResponse::paginated($p, $p->items());
    }

    public function store(Request $r)
    {
        $this->access->require($r->user(), 'announcements.manage');
        $d = Input::request($r, ['title' => 'required|string|max:255', 'body' => 'required|string|max:30000', 'audience_mode' => 'required|in:global,targeted', 'role_ids' => 'sometimes|array|max:8', 'role_ids.*' => 'integer|distinct|exists:roles,id', 'unit_ids' => 'sometimes|array|max:100', 'unit_ids.*' => 'integer|distinct|exists:academic_units,id', 'course_offering_ids' => 'sometimes|array|max:100', 'course_offering_ids.*' => 'integer|distinct|exists:course_offerings,id', 'expires_at' => 'nullable|date_format:Y-m-d\TH:i:s\Z']);
        $v = app(ControlPlane::class)->run($r->user(), 'announcements.manage', function ($actor) use ($d) {
            $roles = $d['role_ids'] ?? [];
            $units = $d['unit_ids'] ?? [];
            $courses = $d['course_offering_ids'] ?? [];
            $global = $this->access->global($actor, 'announcements.manage');
            if ($d['audience_mode'] === 'global') {
                if (! $global) {
                    abort(403);
                }if ($roles || $units || $courses) {
                    Input::fail('audience_mode', 'Global announcements have no target rows.');
                }
            } else {
                if (! $roles && ! $units && ! $courses) {
                    Input::fail('audience_mode', 'Select at least one target dimension.');
                }if (! $global) {
                    if (! $units && ! $courses) {
                        abort(403);
                    }foreach ($units as $unit) {
                        $this->access->requireUnit($actor, 'announcements.manage', (int) $unit);
                    }foreach ($courses as $id) {
                        app(ExaminationAccess::class)->offering($actor, 'announcements.manage', (int) $id);
                    }
                }
            }
            if (isset($d['expires_at']) && CarbonImmutable::parse($d['expires_at']) <= now('UTC')) {
                Input::fail('expires_at', 'Expiry must be in the future.');
            }
            $id = DB::table('announcements')->insertGetId(['created_by' => $actor->id, 'title' => $d['title'], 'body' => $d['body'], 'audience_mode' => $d['audience_mode'], 'expires_at' => isset($d['expires_at']) ? CarbonImmutable::parse($d['expires_at'])->format('Y-m-d H:i:s.u') : null, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            foreach (['role' => $roles, 'unit' => $units, 'course' => $courses] as $type => $values) {
                foreach ($values as $value) {
                    DB::table('announcement_'.$type.'s')->insert(['announcement_id' => $id, match ($type) {
                        'role' => 'role_id','unit' => 'academic_unit_id','course' => 'course_offering_id'
                    } => $value]);
                }
            }
            app(AuditService::class)->record('announcements.created', Announcement::query()->findOrFail($id), $actor, [], ['audience_mode' => $d['audience_mode']]);

            return ['id' => $id, 'published_at' => null];
        });

        return ApiResponse::success($v, status: 201);
    }

    public function publish(Request $r, int $id)
    {
        $this->access->require($r->user(), 'announcements.manage');
        $d = Input::request($r, ['action' => 'required|in:publish,retract']);
        $v = app(ControlPlane::class)->run($r->user(), 'announcements.manage', function ($actor) use ($id, $d) {
            $a = DB::table('announcements')->where('id', $id)->lockForUpdate()->firstOrFail();
            if (! $this->access->global($actor, 'announcements.manage') && $a->created_by !== $actor->id) {
                abort(404);
            }
            if (! $this->access->global($actor, 'announcements.manage')) {
                if ($a->audience_mode === 'global') {
                    abort(403);
                }$units = DB::table('announcement_units')->where('announcement_id', $id)->pluck('academic_unit_id');
                $courses = DB::table('announcement_courses')->where('announcement_id', $id)->pluck('course_offering_id');
                if ($units->isEmpty() && $courses->isEmpty()) {
                    abort(403);
                }foreach ($units as $unit) {
                    $this->access->requireUnit($actor, 'announcements.manage', $unit);
                }foreach ($courses as $course) {
                    app(ExaminationAccess::class)->offering($actor, 'announcements.manage', $course);
                }
            }
            if ($d['action'] === 'publish') {
                if ($a->expires_at && CarbonImmutable::parse($a->expires_at, 'UTC') <= now('UTC')) {
                    Input::fail('action', 'Expired announcements cannot be published.');
                }if (! $a->published_at) {
                    $at = now('UTC')->format('Y-m-d H:i:s.u');
                    DB::table('announcements')->where('id', $id)->update(['published_at' => $at, 'updated_at' => $at]);
                    app(AnnouncementAudience::class)->users($id)->select('users.id')->orderBy('users.id')->chunkById(200, function ($users) use ($id) {
                        foreach ($users as $u) {
                            app(NotificationDispatch::class)->one($u->id, 'announcement:'.$id, 'announcement.published', 'New academic announcement', 'Open announcements to read current authorized content.', null, $id);
                        }
                    }, 'users.id', 'id');
                }
            } else {
                DB::table('announcements')->where('id', $id)->update(['published_at' => null, 'updated_at' => now('UTC')]);
            }
            app(AuditService::class)->record('announcements.'.$d['action'], Announcement::query()->findOrFail($id), $actor, [], ['published' => $d['action'] === 'publish']);

            return ['id' => $id, 'published' => $d['action'] === 'publish'];
        });

        return ApiResponse::success($v);
    }
}
