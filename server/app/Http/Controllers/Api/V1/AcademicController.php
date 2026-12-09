<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AcademicAction;
use App\Services\AcademicPresenter;
use App\Services\AcademicReferences;
use App\Services\AccessControl;
use App\Support\AcademicRegistry;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

abstract class AcademicController extends Controller
{
    protected string $resource;

    public function __construct(private AccessControl $access, private AcademicAction $action, private AcademicPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $d = AcademicRegistry::get($this->resource);
        Gate::authorize('viewAny', $d['model']);
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'string', 'max:200'], 'sort' => ['sometimes', Rule::in($d['sort'])], 'direction' => ['sometimes', Rule::in(['asc', 'desc'])]];
        foreach ($d['filters'] as $field) {
            $rules[$field] = $field === 'status' ? ['sometimes', 'string', 'max:30'] : ($field === 'is_active' ? ['sometimes', 'boolean'] : ['sometimes', 'integer', 'min:1']);
        }
        $data = $request->validate($rules);
        $q = $this->access->scope($request->user(), $d['permission'].'.view', $this->resource, AcademicRegistry::model($this->resource)->newQuery());
        if (in_array($this->resource, ['students', 'instructors'], true)) {
            $q->with('user');
        }
        if ($this->resource === 'instructor-assignments') {
            $q->with('instructor.user');
        }
        foreach ($d['filters'] as $field) {
            if (array_key_exists($field, $data)) {
                $q->where($field, $data[$field]);
            }
        }
        if (! empty($data['search']) && $d['search'] !== []) {
            $q->where(function ($search) use ($data, $d): void {
                foreach ($d['search'] as $column) {
                    $search->orWhere($column, 'like', '%'.$data['search'].'%');
                }
                if (in_array($this->resource, ['students', 'instructors'], true)) {
                    $search->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$data['search'].'%'));
                }
            });
        }
        $pages = $q->orderBy($data['sort'] ?? $d['key'], $data['direction'] ?? 'asc')->paginate((int) ($data['per_page'] ?? 20));

        $writable = $this->access->scope($request->user(), $d['permission'].'.manage', $this->resource, AcademicRegistry::model($this->resource)->newQuery())
            ->whereKey($pages->getCollection()->modelKeys())->pluck($d['key'])->map(fn ($id) => (int) $id)->all();

        $references = app(AcademicReferences::class)->labels($this->resource, $pages->getCollection(), $request->user());

        return ApiResponse::paginated($pages, $pages->getCollection()->map(fn ($m) => $this->presenter->present($this->resource, $m, $request->user(), in_array((int) $m->getKey(), $writable, true), $references))->all());
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $d = AcademicRegistry::get($this->resource);
        $this->access->require($request->user(), $d['permission'].'.view');
        $record = $this->access->scope($request->user(), $d['permission'].'.view', $this->resource, AcademicRegistry::model($this->resource)->newQuery())->findOrFail($id);
        Gate::authorize('view', $record);

        return ApiResponse::success($this->presenter->present($this->resource, $record, $request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $d = AcademicRegistry::get($this->resource);
        Gate::authorize('create', $d['model']);
        $data = $this->validated($request, false);
        $record = $this->action->save($this->resource, $request->user(), $data);

        return ApiResponse::success($this->presenter->present($this->resource, $record, $request->user()), 'Record created.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $d = AcademicRegistry::get($this->resource);
        $this->access->require($request->user(), $d['permission'].'.manage');
        $record = $this->access->scope($request->user(), $d['permission'].'.manage', $this->resource, AcademicRegistry::model($this->resource)->newQuery())->findOrFail($id);
        Gate::authorize('update', $record);
        $record = $this->action->save($this->resource, $request->user(), $this->validated($request, true), $id);

        return ApiResponse::success($this->presenter->present($this->resource, $record, $request->user()), 'Record updated.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $d = AcademicRegistry::get($this->resource);
        $this->access->require($request->user(), $d['permission'].'.manage');
        $record = $this->access->scope($request->user(), $d['permission'].'.manage', $this->resource, AcademicRegistry::model($this->resource)->newQuery())->findOrFail($id);
        Gate::authorize('delete', $record);
        $this->action->delete($this->resource, $request->user(), $id);

        return ApiResponse::success(null, 'Unused association/reference removed.');
    }

    private function validated(Request $request, bool $update): array
    {
        $d = AcademicRegistry::get($this->resource);
        if (array_diff(array_keys($request->all()), $d['fields']) !== []) {
            throw ValidationException::withMessages(['fields' => ['An unsupported field was supplied.']]);
        }

        return $request->validate(AcademicRegistry::rules($this->resource, $update));
    }
}
