<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AccessControl;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditController extends Controller
{
    public function __construct(private AccessControl $access) {}

    private function query(Request $r): Builder
    {
        $actor = $r->user();
        $this->access->require($actor, 'audit.view');
        $query = AuditLog::query();
        if ($this->access->global($actor, 'audit.view')) {
            return $query;
        }
        $unitIds = $this->access->unitIds($actor, 'audit.view');

        return $query->where(function (Builder $or) use ($actor, $unitIds): void {
            $or->where('actor_id', $actor->id);
            if ($unitIds !== []) {
                $or->orWhereHas('unitScopes', fn (Builder $scope) => $scope->whereIn('academic_unit_id', $unitIds));
            }
        });
    }

    public function index(Request $r): JsonResponse
    {
        $query = $this->query($r);
        $d = $r->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'actor_id' => ['sometimes', 'integer', 'min:1'], 'action' => ['sometimes', 'string', 'max:100'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => array_filter(['sometimes', 'date_format:Y-m-d', $r->filled('from') ? 'after_or_equal:from' : null])]);
        if (isset($d['actor_id'])) {
            $query->where('actor_id', $d['actor_id']);
        }
        if (isset($d['action'])) {
            $query->where('action', $d['action']);
        }
        if (isset($d['from'])) {
            $query->where('created_at', '>=', $d['from'].' 00:00:00');
        }
        if (isset($d['to'])) {
            $query->where('created_at', '<', date('Y-m-d', strtotime($d['to'].' +1 day')).' 00:00:00');
        }
        $pages = $query->orderByDesc('id')->paginate((int) ($d['per_page'] ?? 20));

        return ApiResponse::paginated($pages, $pages->getCollection()->map(fn ($record) => $record->toArray())->all());
    }

    public function show(Request $r, int $id): JsonResponse
    {
        return ApiResponse::success($this->query($r)->findOrFail($id)->toArray());
    }
}
