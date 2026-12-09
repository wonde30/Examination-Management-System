<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return ApiResponse::success(['status' => 'alive'], 'The API process is running.');
    }

    public function ready(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            if (! Schema::hasTable('users') || ! Schema::hasTable('roles') || ! Schema::hasTable('migrations')) {
                return ApiResponse::failure('The service is not ready.', 503, 'NOT_READY');
            }
        } catch (Throwable $exception) {
            // Only an exception class is logged here; response and log do not disclose connection credentials.
            Log::warning('readiness.failed', ['exception_type' => $exception::class]);

            return ApiResponse::failure('The service is not ready.', 503, 'NOT_READY');
        }

        return ApiResponse::success(['status' => 'ready'], 'Foundation dependencies are reachable.');
    }
}
