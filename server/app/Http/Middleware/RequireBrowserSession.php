<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

final class RequireBrowserSession
{
    public function handle(Request $request, Closure $next, string $mode = 'authenticated'): Response
    {
        // This project has no personal-access-token table or bearer-token authentication.
        if ($request->bearerToken() !== null) {
            throw new AuthenticationException;
        }
        if (! EnsureFrontendRequestsAreStateful::fromFrontend($request) || ! $request->hasSession()) {
            if ($mode === 'login') {
                abort(419);
            }
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
