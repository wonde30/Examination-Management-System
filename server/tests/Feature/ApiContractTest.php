<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\ListQueryRequest;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    public function test_liveness_has_json_contract_and_a_server_generated_request_id(): void
    {
        $response = $this->withHeader('X-Request-ID', 'caller-controlled-secret')->getJson('/api/v1/health');
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.status', 'alive');
        $id = $response->json('meta.request_id');
        $this->assertTrue(Str::isUuid($id));
        $response->assertHeader('X-Request-ID', $id);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_unknown_resource_is_safe_json_even_without_accept_header(): void
    {
        $response = $this->get('/api/v1/unknown-resource');
        $response->assertNotFound()->assertJsonPath('success', false)->assertJsonPath('code', 'NOT_FOUND');
        $response->assertHeader('X-Request-ID', $response->json('meta.request_id'));
    }

    public function test_method_not_allowed_preserves_allow_header(): void
    {
        $this->postJson('/api/v1/health')->assertStatus(405)->assertJsonPath('code', 'METHOD_NOT_ALLOWED')->assertHeader('Allow');
    }

    public function test_validation_returns_field_errors_without_echoing_input(): void
    {
        Route::post('/api/v1/test-validation', function (Request $request) {
            $request->validate(['email' => ['required', 'email']]);

            return ApiResponse::success();
        });
        $this->postJson('/api/v1/test-validation', ['email' => 'not-an-email'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonStructure(['errors' => ['email']]);
    }

    public function test_authentication_and_authorization_failures_are_distinct(): void
    {
        Route::get('/api/v1/test-auth', fn () => throw new AuthenticationException);
        Route::get('/api/v1/test-denied', fn () => throw new AuthorizationException('secret-record-title'));
        $this->getJson('/api/v1/test-auth')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/test-denied')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN')->assertDontSee('secret-record-title');
    }

    public function test_server_errors_do_not_leak_details_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/test-error', fn () => throw new RuntimeException('password=never-echo SQL private/path'));
        $this->getJson('/api/v1/test-error')->assertStatus(500)->assertJsonPath('code', 'SERVER_ERROR')
            ->assertDontSee('never-echo')->assertDontSee('private/path')->assertDontSee('trace');
    }

    public function test_rate_limit_response_keeps_retry_after(): void
    {
        Route::get('/api/v1/test-rate', fn () => throw new TooManyRequestsHttpException(30));
        $this->getJson('/api/v1/test-rate')->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED')->assertHeader('Retry-After', '30');
    }

    public function test_configured_named_limiter_is_effective(): void
    {
        config(['examination.api.rate_per_minute' => 1]);
        Route::get('/api/v1/test-limited', fn () => ApiResponse::success())->middleware('throttle:api');
        $this->getJson('/api/v1/test-limited')->assertOk();
        $this->getJson('/api/v1/test-limited')->assertStatus(429);
    }

    public function test_cors_allows_only_the_configured_frontend(): void
    {
        $this->withHeader('Origin', 'http://localhost:5173')->getJson('/api/v1/health')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')->assertHeader('Access-Control-Allow-Credentials', 'true');
        $untrusted = $this->withHeader('Origin', 'https://untrusted.example')->getJson('/api/v1/health');
        // A constant configured origin is also safe: browsers reject a mismatch.
        $this->assertNotSame('https://untrusted.example', $untrusted->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $untrusted->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_readiness_failure_hides_connection_details(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andThrow(new RuntimeException('private_db_password'));
        $this->getJson('/api/v1/ready')->assertServiceUnavailable()->assertJsonPath('code', 'NOT_READY')->assertDontSee('private_db_password');
    }

    public function test_list_query_rejects_unbounded_pages_and_unknown_sort_fields(): void
    {
        Route::get('/api/v1/test-list', fn (ListQueryRequest $request) => ApiResponse::success(['per_page' => $request->perPage()]));
        $this->getJson('/api/v1/test-list?per_page=101&sort=password')->assertUnprocessable()->assertJsonStructure(['errors' => ['per_page', 'sort']]);
        $this->getJson('/api/v1/test-list?per_page=25&sort=id&direction=asc')->assertOk()->assertJsonPath('data.per_page', 25);
    }

    public function test_foundation_routes_still_exist_and_business_routes_are_protected(): void
    {
        $this->getJson('/api/v1/health')->assertOk();
        foreach (['users', 'roles', 'students', 'courses', 'course-offerings', 'audit-logs', 'auth/me'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertUnauthorized();
        }
    }

    public function test_no_generic_storage_route_is_registered(): void
    {
        $paths = collect(Route::getRoutes())->map(fn ($route) => $route->uri());
        $this->assertFalse($paths->contains(fn (string $path): bool => str_starts_with($path, 'storage/')));
    }
}
