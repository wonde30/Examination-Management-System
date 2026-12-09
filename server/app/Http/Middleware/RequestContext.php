<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid(); // Do not trust caller-supplied correlation IDs.
        $request->attributes->set('request_id', $id);
        Log::withContext(['request_id' => $id]);
        $start = hrtime(true);
        $response = null;

        try {
            $response = $next($request);
            $response->headers->set('X-Request-ID', $id);
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('X-Frame-Options', 'DENY');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            if ($request->is('api/*')) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }

            return $response;
        } finally {
            // Deliberately exclude query strings, request/response bodies, tokens and headers.
            Log::info('http.request.completed', [
                'method' => $request->method(),
                'route' => $request->route()?->uri() ?? 'unmatched',
                'status' => $response?->getStatusCode() ?? 500,
                'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 2),
            ]);
            Log::withoutContext();
        }
    }
}
