<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AccountAction;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class UserController extends Controller
{
    public function __construct(private AccountAction $action, private AccessControl $access) {}

    private function present(User $u): array
    {
        return $u->only(['id', 'name', 'email', 'is_active']);
    }

    public function index(Request $r): JsonResponse
    {
        Gate::authorize('viewAny', User::class);
        $d = $r->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'search' => ['sometimes', 'string', 'max:200'], 'is_active' => ['sometimes', 'boolean'], 'role_id' => ['sometimes', 'integer', 'min:1']]);
        $q = User::query();
        if (isset($d['is_active'])) {
            $q->where('is_active', $d['is_active']);
        }
        if (isset($d['role_id'])) {
            $q->whereHas('roleAssignments', fn ($x) => $x->where('role_id', $d['role_id']));
        }
        if (! empty($d['search'])) {
            $q->where(fn ($x) => $x->where('name', 'like', '%'.$d['search'].'%')->orWhere('email', 'like', '%'.$d['search'].'%'));
        }
        $pages = $q->orderBy('id')->paginate((int) ($d['per_page'] ?? 20));

        return ApiResponse::paginated($pages, $pages->getCollection()->map(fn ($u) => $this->present($u))->all());
    }

    public function show(Request $r, int $id): JsonResponse
    {
        Gate::authorize('viewAny', User::class);
        $user = User::query()->findOrFail($id);
        Gate::authorize('view', $user);

        return ApiResponse::success($this->present($user));
    }

    public function store(Request $r): JsonResponse
    {
        Gate::authorize('create', User::class);
        $this->keys($r, ['name', 'email', 'password', 'password_confirmation', 'is_active']);
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:254', Rule::unique('users', 'email')], 'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()], 'is_active' => ['sometimes', 'boolean']]);

        return ApiResponse::success($this->present($this->action->save($r->user(), $d)), 'Account created. Configure its roles and academic profile explicitly.', 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        Gate::authorize('create', User::class);
        $user = User::query()->findOrFail($id);
        Gate::authorize('update', $user);
        $this->keys($r, ['name', 'email', 'is_active']);
        $d = $r->validate(['name' => ['sometimes', 'string', 'max:120'], 'email' => ['sometimes', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($user->id)], 'is_active' => ['sometimes', 'boolean']]);

        return ApiResponse::success($this->present($this->action->save($r->user(), $d, $user->id)), 'Account updated.');
    }

    public function password(Request $r, int $id): JsonResponse
    {
        $this->access->require($r->user(), 'users.reset_password', true);
        $user = User::query()->findOrFail($id);
        Gate::authorize('resetPassword', $user);
        $this->keys($r, ['password', 'password_confirmation']);
        $d = $r->validate(['password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()]]);
        $this->action->resetPassword($r->user(), $user->id, $d['password']);

        return ApiResponse::success(null, 'Password reset. Existing sessions are invalidated.');
    }

    private function keys(Request $r, array $allowed): void
    {
        if (array_diff(array_keys($r->all()), $allowed) !== []) {
            throw ValidationException::withMessages(['fields' => ['Unsupported account fields. Use the separate role/profile endpoints.']]);
        }
    }
}
