<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

/** Health check cho monitoring / load balancer: kiểm tra cả kết nối DB. */
class HealthController extends Controller
{
    public function __invoke()
    {
        try {
            DB::connection()->getPdo();
            $db = 'ok';
        } catch (\Throwable) {
            $db = 'down';
        }

        return response()->json([
            'status' => $db === 'ok' ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'database' => $db,
            'time' => now()->toIso8601String(),
        ], $db === 'ok' ? 200 : 503);
    }
}
