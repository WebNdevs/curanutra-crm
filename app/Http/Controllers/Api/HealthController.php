<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Outbox;
use App\Models\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function show(): JsonResponse
    {
        $dbOk = true;
        try {
            DB::select('SELECT 1');
        } catch (\Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'status' => $dbOk ? 'healthy' : 'degraded',
            'app' => 'curanutra-crm',
            'queues' => [
                'webhook_failed' => WebhookEvent::query()->whereIn('status', ['retry', 'dead_letter'])->count(),
                'outbox_pending' => Outbox::query()->whereIn('status', ['pending', 'retry'])->count(),
            ],
            'timestamp_utc' => now('UTC')->toIso8601String(),
        ]);
    }
}
