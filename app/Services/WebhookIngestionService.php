<?php

namespace App\Services;

use App\Models\Outbox;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class WebhookIngestionService
{
    /**
     * Durable webhook inbox + transactional outbox creation with idempotency.
     *
     * @return array{event: WebhookEvent, duplicate: bool}
     */
    public function ingest(string $provider, string $externalEventId, string $eventType, array $payload): array
    {
        $provider = substr($provider, 0, 40);
        $externalEventId = substr($externalEventId, 0, 190);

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
        $keySuffix = strlen($externalEventId) > 140
            ? ('sha256_' . hash('sha256', $externalEventId))
            : $externalEventId;

        try {
            return DB::transaction(function () use ($provider, $externalEventId, $eventType, $hash, $rawJson, $keySuffix) {
                $event = WebhookEvent::query()->create([
                    'provider' => $provider,
                    'external_event_id' => $externalEventId,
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
                    'idempotency_key' => substr('wh-' . $provider . '-' . $keySuffix, 0, 190),
                ]);

                return ['event' => $event, 'duplicate' => false];
            });
        } catch (UniqueConstraintViolationException $e) {
            $raceExisting = WebhookEvent::query()
                ->where('provider', $provider)
                ->where('external_event_id', $externalEventId)
                ->first();

            if ($raceExisting) {
                return ['event' => $raceExisting, 'duplicate' => true];
            }

            throw $e;
        }
    }
}
