<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * GET /api/v1/health — liveness for uptime monitors (NFR-05).
 * Reveals no versions, hostnames or error details (SEC-03).
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $databaseOk = true;
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            report($e);
            $databaseOk = false;
        }

        return response()->json([
            'status' => $databaseOk ? 'ok' : 'degraded',
            'time' => now('UTC')->toIso8601ZuluString(),
        ], $databaseOk ? 200 : 503);
    }
}
