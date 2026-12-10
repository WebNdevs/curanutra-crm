<?php

namespace App\Services;

use App\Models\Outbox;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

class OutboxDispatcherService
{
    private const RETRY_DELAYS_MINUTES = [1, 5, 15, 60];

    /**
     * Push pending outbox events to configured n8n webhook receiver with HMAC signature.
     *
     * @return array{dispatched: int, failed: int, skipped_reason?: string}
     */
    public function dispatchPending(int $limit = 20): array
    {
        $baseUrl = rtrim((string) Setting::getVal('n8n_webhook_base_url', ''), '/');
        if ($baseUrl === '') {
            return ['dispatched' => 0, 'failed' => 0, 'skipped_reason' => 'n8n_webhook_base_url_not_set'];
        }

        $now = now();

        // Reclaim expired leases first.
        Outbox::query()
            ->where('status', 'processing')
            ->whereNotNull('lease_expires_at')
            ->where('lease_expires_at', '<', $now)
            ->update([
                'status' => 'retry',
                'locked_by' => null,
                'locked_at' => null,
                'lease_expires_at' => null,
            ]);

        $rows = Outbox::query()
            ->whereIn('status', ['pending', 'retry'])
            ->where(function ($q) use ($now) {
                $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $dispatched = 0;
        $failed = 0;
        $secret = (string) config('services.bridge.hmac_secret', '');

        foreach ($rows as $row) {
            $row->update([
                'status' => 'processing',
                'locked_by' => 'artisan-dispatcher',
                'locked_at' => $now,
                'lease_expires_at' => $now->copy()->addMinutes(2),
            ]);

            $payload = json_decode((string) $row->payload_json, true) ?: [];
            $body = [
                'outbox_id' => $row->id,
                'event_type' => $row->event_type,
                'aggregate_type' => $row->aggregate_type,
                'aggregate_id' => $row->aggregate_id,
                'idempotency_key' => $row->idempotency_key,
                'payload' => $payload,
                'sent_at_utc' => now('UTC')->toIso8601String(),
            ];

            $headers = ['Accept' => 'application/json'];
            if ($secret !== '') {
                $headers['X-CuraNutra-Signature'] = hash_hmac('sha256', (string) json_encode($body), $secret);
            }

            $isMessenger = str_starts_with($row->event_type, 'messenger.')
                || (($payload['channel'] ?? null) === 'messenger')
                || (($payload['provider'] ?? null) === 'messenger');
            $webhookPath = $isMessenger ? '/webhook/curanutra-messenger' : '/webhook/curanutra-crm-outbox';

            try {
                $response = Http::timeout(8)->withHeaders($headers)->post($baseUrl . $webhookPath, $body);

                if ($response->successful()) {
                    $row->update([
                        'status' => 'published',
                        'locked_by' => null,
                        'locked_at' => null,
                        'lease_expires_at' => null,
                        'last_error_code' => null,
                    ]);
                    $dispatched++;
                } else {
                    $this->markRetryOrDeadLetter($row, 'http_' . $response->status());
                    $failed++;
                }
            } catch (\Throwable $e) {
                $this->markRetryOrDeadLetter($row, 'network_exception');
                $failed++;
            }
        }

        return ['dispatched' => $dispatched, 'failed' => $failed];
    }

    private function markRetryOrDeadLetter(Outbox $row, string $errorCode): void
    {
        $attempts = $row->attempts + 1;
        $maxRetries = count(self::RETRY_DELAYS_MINUTES);

        if ($attempts > $maxRetries) {
            $row->update([
                'status' => 'dead_letter',
                'attempts' => $attempts,
                'last_error_code' => substr($errorCode, 0, 100),
                'locked_by' => null,
                'locked_at' => null,
                'lease_expires_at' => null,
            ]);
            return;
        }

        $delayMins = self::RETRY_DELAYS_MINUTES[$attempts - 1];
        $row->update([
            'status' => 'retry',
            'attempts' => $attempts,
            'next_attempt_at' => now()->addMinutes($delayMins),
            'last_error_code' => substr($errorCode, 0, 100),
            'locked_by' => null,
            'locked_at' => null,
            'lease_expires_at' => null,
        ]);
    }
}
