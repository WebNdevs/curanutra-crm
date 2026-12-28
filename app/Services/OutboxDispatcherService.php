<?php

namespace App\Services;

use App\Models\Outbox;
use App\Models\Setting;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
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

        if ($this->isUnsafeBaseUrl($baseUrl)) {
            return ['dispatched' => 0, 'failed' => 0, 'skipped_reason' => 'unsafe_n8n_webhook_base_url'];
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

        $rows = DB::transaction(function () use ($limit, $now) {
            $batch = Outbox::query()
                ->whereIn('status', ['pending', 'retry'])
                ->where(function ($q) use ($now) {
                    $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
                })
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            foreach ($batch as $row) {
                $row->update([
                    'status' => 'processing',
                    'locked_by' => 'artisan-dispatcher',
                    'locked_at' => $now,
                    'lease_expires_at' => $now->copy()->addMinutes(2),
                ]);
            }

            return $batch;
        });

        $dispatched = 0;
        $failed = 0;
        $secret = (string) config('services.bridge.hmac_secret', '');

        $leadgenIds = $rows->filter(function (Outbox $row) {
            if ($row->aggregate_type !== 'webhook_event') {
                return false;
            }
            $payload = json_decode((string) $row->payload_json, true) ?: [];
            return str_starts_with($row->event_type, 'facebook_lead_ads.') || (($payload['provider'] ?? null) === 'facebook_lead_ads');
        })->pluck('aggregate_id')->unique()->all();

        $leadgenEventsById = !empty($leadgenIds)
            ? WebhookEvent::query()->whereIn('id', $leadgenIds)->get()->keyBy('id')
            : collect();

        $targets = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row->payload_json, true) ?: [];
            $isLeadgen = $row->aggregate_type === 'webhook_event'
                && (str_starts_with($row->event_type, 'facebook_lead_ads.')
                    || (($payload['provider'] ?? null) === 'facebook_lead_ads'));

            $leadgenEvent = null;
            if ($isLeadgen) {
                $leadgenEvent = $leadgenEventsById->get($row->aggregate_id);
                $decodedEvent = $leadgenEvent ? json_decode((string) $leadgenEvent->payload_redacted, true) : null;
                if (!is_array($decodedEvent) || empty($decodedEvent)) {
                    $row->update([
                        'status' => 'dead_letter',
                        'last_error_code' => 'missing_webhook_payload',
                        'locked_by' => null,
                        'locked_at' => null,
                        'lease_expires_at' => null,
                    ]);
                    $failed++;
                    continue;
                }
                $body = $decodedEvent;
                $webhookPath = '/webhook/curanutra-fb-leadgen';
            } else {
                $body = [
                    'outbox_id' => $row->id,
                    'event_type' => $row->event_type,
                    'aggregate_type' => $row->aggregate_type,
                    'aggregate_id' => $row->aggregate_id,
                    'idempotency_key' => $row->idempotency_key,
                    'payload' => $payload,
                    'sent_at_utc' => now('UTC')->toIso8601String(),
                ];
                $isMessenger = str_starts_with($row->event_type, 'messenger.')
                    || (($payload['channel'] ?? null) === 'messenger')
                    || (($payload['provider'] ?? null) === 'messenger');
                $isInstagram = str_starts_with($row->event_type, 'instagram.')
                    || (($payload['channel'] ?? null) === 'instagram')
                    || (($payload['provider'] ?? null) === 'instagram');
                $webhookPath = $isMessenger
                    ? '/webhook/curanutra-messenger'
                    : ($isInstagram ? '/webhook/curanutra-instagram' : '/webhook/curanutra-crm-outbox');
            }

            $headers = ['Accept' => 'application/json'];
            if ($isLeadgen && $leadgenEvent) {
                $headers['X-CuraNutra-Webhook-Event-Id'] = (string) $leadgenEvent->id;
                $headers['X-CuraNutra-Outbox-Id'] = (string) $row->id;
            }
            if ($secret !== '') {
                $headers['X-CuraNutra-Signature'] = hash_hmac('sha256', (string) json_encode($body), $secret);
            }

            $targets[(string) $row->id] = [
                'row' => $row,
                'leadgenEvent' => $leadgenEvent,
                'url' => $baseUrl . $webhookPath,
                'headers' => $headers,
                'body' => $body,
            ];
        }

        foreach (array_chunk($targets, 20, true) as $chunk) {
            if (count($chunk) === 1) {
                $item = reset($chunk);
                $key = array_key_first($chunk);
                try {
                    $responses = [$key => Http::timeout(8)->withoutRedirecting()->withHeaders($item['headers'])->post($item['url'], $item['body'])];
                } catch (\Throwable $e) {
                    $responses = [$key => $e];
                }
            } else {
                $responses = Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($chunk) {
                    $reqs = [];
                    foreach ($chunk as $key => $item) {
                        $reqs[$key] = $pool->as((string) $key)
                            ->timeout(8)
                            ->withoutRedirecting()
                            ->withHeaders($item['headers'])
                            ->post($item['url'], $item['body']);
                    }
                    return $reqs;
                });
            }

            foreach ($chunk as $key => $item) {
                $row = $item['row'];
                $leadgenEvent = $item['leadgenEvent'];
                $response = $responses[$key] ?? null;

                if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                    $row->update([
                        'status' => 'published',
                        'locked_by' => null,
                        'locked_at' => null,
                        'lease_expires_at' => null,
                        'last_error_code' => null,
                    ]);
                    if ($leadgenEvent) {
                        $leadgenEvent->update([
                            'status' => 'processed',
                            'processed_at' => now(),
                            'last_error_code' => null,
                        ]);
                    }
                    $dispatched++;
                } elseif ($response instanceof \Illuminate\Http\Client\Response) {
                    $this->markRetryOrDeadLetter($row, 'http_' . $response->status());
                    $failed++;
                } else {
                    $this->markRetryOrDeadLetter($row, 'network_exception');
                    $failed++;
                }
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

    private function isUnsafeBaseUrl(string $baseUrl): bool
    {
        $parsed = parse_url($baseUrl);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $rawHost = strtolower((string) ($parsed['host'] ?? ''));
        $host = trim($rawHost, '[]');

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return true;
        }

        if (str_starts_with($host, '169.254.') || $host === 'metadata.google.internal' || str_starts_with($host, 'fd00:ec2:')) {
            return true;
        }

        if (!app()->isProduction()) {
            return false;
        }

        if ($scheme !== 'https') {
            return true;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        $resolved = @gethostbynamel($host);
        if (is_array($resolved)) {
            foreach ($resolved as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return true;
                }
            }
        }

        return false;
    }
}
