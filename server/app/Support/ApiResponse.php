<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class ApiResponse
{
    public static function requestId(): string
    {
        $request = request();
        $id = $request->attributes->get('request_id');
        if (! is_string($id)) {
            $id = (string) Str::uuid();
            $request->attributes->set('request_id', $id);
        }

        return $id;
    }

    public static function success(mixed $data = null, string $message = 'Request completed.', int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => [...$meta, 'request_id' => self::requestId()],
        ], $status)->header('X-Request-ID', self::requestId());
    }

    public static function failure(string $message, int $status, string $code, array $errors = [], array $headers = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'code' => $code,
            'errors' => (object) $errors,
            'meta' => ['request_id' => self::requestId()],
        ], $status, $headers)->header('X-Request-ID', self::requestId());
    }

    /** Pass resource-transformed items, never a raw unreviewed model collection. */
    public static function paginated(LengthAwarePaginator $paginator, array $items): JsonResponse
    {
        return self::success($items, meta: [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
