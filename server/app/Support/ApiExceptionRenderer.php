<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionRenderer
{
    public function render(Throwable $exception, Request $request): JsonResponse
    {
        if ($exception instanceof QueryException && in_array((int) ($exception->errorInfo[1] ?? 0), [1062, 1451, 1452, 3819], true)) {
            return ApiResponse::failure('The request conflicts with an existing record or relationship.', 409, 'CONFLICT');
        }

        if ($exception instanceof ValidationException) {
            return ApiResponse::failure('The submitted data is invalid.', 422, 'VALIDATION_FAILED', $exception->errors());
        }

        if ($exception instanceof AuthenticationException) {
            return ApiResponse::failure('Authentication is required.', 401, 'UNAUTHENTICATED');
        }

        if ($exception instanceof AuthorizationException) {
            return ApiResponse::failure('You are not permitted to perform this action.', 403, 'FORBIDDEN');
        }

        if ($exception instanceof ModelNotFoundException) {
            return ApiResponse::failure('The requested resource was not found.', 404, 'NOT_FOUND');
        }

        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        [$message, $code] = match ($status) {
            400 => ['The request could not be processed.', 'BAD_REQUEST'],
            401 => ['Authentication is required.', 'UNAUTHENTICATED'],
            403 => ['You are not permitted to perform this action.', 'FORBIDDEN'],
            404 => ['The requested resource was not found.', 'NOT_FOUND'],
            405 => ['This HTTP method is not allowed.', 'METHOD_NOT_ALLOWED'],
            409 => ['The request conflicts with the current record state.', 'CONFLICT'],
            419 => ['Your session or request-verification token has expired.', 'SESSION_EXPIRED'],
            429 => ['Too many requests. Please try again later.', 'RATE_LIMITED'],
            503 => ['The service is temporarily unavailable.', 'SERVICE_UNAVAILABLE'],
            default => ['An unexpected error occurred. Reference the request ID when reporting it.', 'SERVER_ERROR'],
        };

        // Never echo SQL, exception messages, paths, credentials or stack traces, even in debug mode.
        return ApiResponse::failure($message, $status, $code, headers: $headers);
    }
}
