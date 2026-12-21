<?php

namespace App\Services;

use App\Models\Outbox;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebhookIngestionService
{
    /**
     * Durable webhook inbox + transactional outbox creation with idempotency.
     *
     * @return array{event: WebhookEvent, duplicate: bool}
     */
    public function ingest(string $provider, string $externalEventId, string $eventType, array $payload): array
    {
        $existing = WebhookEvent::query()
            ->where('provider', $provider)
            ->where('external_event_id', $externalEventId)
            ->first();

        if ($existing) {
            return ['event' => $existing, 'duplicate' => true];
        }

        $redacted = AuditService::redactRecursive($payload);
        $rawJson = json_encode($redacted);
        $hash = hash('sha256', (string) $rawJson);

        return DB::transaction(function () use ($provider, $externalEventId, $eventType, $hash, $rawJson) {
            $event = WebhookEvent::query()->create([
                'provider' => substr($provider, 0, 40),
                'external_event_id' => substr($externalEventId, 0, 190),
                'event_type' => substr($eventType, 0, 100),
                'payload_hash' => $hash,
                'payload_redacted' => $rawJson,
                'status' => 'received',
                'attempts' => 0,
                'received_at' => now(),
            ]);

            $outboxEventType = match ($provider) {
                'messenger' => 'messenger.webhook.received',
                'instagram' => 'instagram.webhook.received',
                'facebook_lead_ads' => 'facebook_lead_ads.webhook.received',
                default => 'webhook.received',
            };

            Outbox::query()->create([
                'event_type' => $outboxEventType,
                'aggregate_type' => 'webhook_event',
                'aggregate_id' => $event->id,
                'payload_json' => json_encode([
                    'webhook_event_id' => $event->id,
                    'provider' => $provider,
                    'event_type' => $eventType,
                ]),
                'status' => 'pending',
                'idempotency_key' => 'wh-' . $provider . '-' . Str::limit($externalEventId, 140, ''),
            ]);

            return ['event' => $event, 'duplicate' => false];
        });
    }
}
