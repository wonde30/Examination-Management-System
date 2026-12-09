<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class BatchTwoTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
    }

    protected function role(User $user, string $code, string $mode, array $units = []): int
    {
        $role = Role::query()->where('code', $code)->firstOrFail();
        $id = DB::table('role_user')->insertGetId(['user_id' => $user->id, 'role_id' => $role->id, 'scope_mode' => $mode]);
        foreach ($units as $unit) {
            DB::table('user_unit_scopes')->insert(['role_user_id' => $id, 'academic_unit_id' => $unit]);
        }

        return $id;
    }

    protected function admin(): User
    {
        $user = User::factory()->create();
        $this->role($user, 'system_administrator', 'global');

        return $user;
    }

    protected function browser(User $user): static
    {
        $this->app['session']->invalidate();
        Auth::forgetGuards();
        $user->refresh();
        $this->actingAs($user, 'web');
        $this->withSession(['auth_version' => $user->auth_version]);

        return $this;
    }

    protected function capability(string $role, string $code): void
    {
        DB::table('permission_role')->insertOrIgnore(['role_id' => Role::query()->where('code', $role)->value('id'), 'permission_id' => DB::table('permissions')->where('code', $code)->value('id')]);
    }
}
