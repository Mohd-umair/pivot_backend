<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Liveness + database check for load balancers and monitoring.
 * Deliberately reveals no versions or environment details.
 */
final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $database = 'ok';
        } catch (Throwable) {
            $database = 'down';
        }

        return response()->json(
            ['status' => $database === 'ok' ? 'ok' : 'degraded', 'database' => $database],
            $database === 'ok' ? 200 : 503,
        );
    }
}
