<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureActiveSession;
use App\Http\Middleware\RequestContext;
use App\Http\Middleware\RequireBrowserSession;
use App\Http\Middleware\TrustConfiguredProxies;
use App\Support\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestContext::class);
        $middleware->statefulApi();
        // API guests always use the JSON 401 contract, even with an HTML Accept header.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');
        // Preserve exact submitted answer text; normal Laravel trimming still applies elsewhere.
        $middleware->trimStrings(except: [fn (Request $r): bool => $r->is('api/v1/student/attempts/*/answers')]);
        $middleware->convertEmptyStringsToNull(except: [fn (Request $r): bool => $r->is('api/v1/student/attempts/*/answers')]);
        $middleware->alias([
            'browser.session' => RequireBrowserSession::class,
            'active.session' => EnsureActiveSession::class,
        ]);
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->context(fn (): array => [
            'request_id' => request()->attributes->get('request_id'),
        ]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return app(ApiExceptionRenderer::class)->render($exception, $request);
        });
    })->create();
