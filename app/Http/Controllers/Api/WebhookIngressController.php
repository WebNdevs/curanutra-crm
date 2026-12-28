<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WebhookIngestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WebhookIngressController extends Controller
{
    private const ALLOWED_CHANNELS = ['whatsapp', 'instagram', 'facebook_lead_ads', 'messenger', 'website', 'woocommerce'];

    /**
     * Meta webhook verification challenge (GET /api/v1/events/{channel}).
     */
    public function challenge(Request $request, string $channel): Response|JsonResponse
    {
        if (!in_array($channel, self::ALLOWED_CHANNELS, true)) {
            return response()->json(['code' => 'unsupported_channel', 'message' => 'Unknown channel.'], 404);
        }

        $expectedToken = (string) config('services.meta.verify_token', '');
        $mode = (string) $request->query('hub_mode', '');
        $token = (string) $request->query('hub_verify_token', '');
        $challenge = (string) $request->query('hub_challenge', '');

        if ($expectedToken === '' || $mode !== 'subscribe' || !hash_equals($expectedToken, $token)) {
            return response()->json(['code' => 'forbidden', 'message' => 'Verification failed.'], 403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Durable webhook ingress (POST /api/v1/events/{channel}).
     */
    public function ingest(Request $request, string $channel, WebhookIngestionService $ingestion): JsonResponse
    {
        if (!in_array($channel, self::ALLOWED_CHANNELS, true)) {
            return response()->json(['code' => 'unsupported_channel', 'message' => 'Unknown channel.'], 404);
        }

        if (!$this->verifySignature($request, $channel)) {
            return response()->json(['code' => 'invalid_signature', 'message' => 'Signature verification failed.'], 401);
        }

        $payload = $request->json()->all();
        if (!is_array($payload) || empty($payload)) {
            return response()->json(['code' => 'invalid_payload', 'message' => 'Empty or malformed JSON payload.'], 400);
        }

        if ($channel === 'messenger' && isset($payload['object']) && $payload['object'] !== 'page') {
            return response()->json([
                'code' => 'channel_mismatch',
                'message' => 'Payload object does not match Facebook Messenger page events.',
            ], 422);
        }

        if ($channel === 'instagram' && isset($payload['object']) && $payload['object'] !== 'instagram') {
            return response()->json([
                'code' => 'channel_mismatch',
                'message' => 'Payload object does not match Instagram events.',
            ], 422);
        }

        if ($channel === 'whatsapp' && isset($payload['object']) && $payload['object'] !== 'whatsapp_business_account') {
            return response()->json([
                'code' => 'channel_mismatch',
                'message' => 'Payload object does not match WhatsApp Business Account events.',
            ], 422);
        }

        $unitPayloads = $this->splitMetaBatchPayloads($channel, $payload);
        if (count($unitPayloads) > 1) {
            $eventIds = [];
            $allDuplicates = true;
            foreach ($unitPayloads as $subPayload) {
                $subEffective = (in_array($channel, ['messenger', 'instagram'], true) && $this->isLeadgenPayload($subPayload))
                    ? 'facebook_lead_ads'
                    : $channel;
                $subExtId = $this->resolveExternalEventId($request, $subEffective, $subPayload);
                $subType = $this->resolveEventType($subEffective, $subPayload);
                $res = $ingestion->ingest($subEffective, Str::limit($subExtId, 190, ''), $subType, $subPayload);
                $eventIds[] = $res['event']->id;
                if (!$res['duplicate']) {
                    $allDuplicates = false;
                }
            }

            return response()->json([
                'accepted' => true,
                'duplicate' => $allDuplicates,
                'internal_event_id' => $eventIds[0],
                'internal_event_ids' => $eventIds,
            ], $allDuplicates ? 200 : 202);
        }

        // Meta uses one Page/IG webhook URL for Messenger/IG and Lead Ads; route leadgen cleanly without mixing channels.
        $effectiveChannel = (in_array($channel, ['messenger', 'instagram'], true) && $this->isLeadgenPayload($payload))
            ? 'facebook_lead_ads'
            : $channel;

        $externalId = $this->resolveExternalEventId($request, $effectiveChannel, $payload);
        $eventType = $this->resolveEventType($effectiveChannel, $payload);
        $result = $ingestion->ingest($effectiveChannel, Str::limit($externalId, 190, ''), $eventType, $payload);

        return response()->json([
            'accepted' => true,
            'duplicate' => $result['duplicate'],
            'internal_event_id' => $result['event']->id,
        ], $result['duplicate'] ? 200 : 202);
    }

    /**
     * Split batched Meta entry/messaging/changes webhooks into individual unit payloads
     * so every event gets a distinct external_event_id and none are silently dropped.
     *
     * @return array<int, array<string, mixed>>
     */
    private function splitMetaBatchPayloads(string $channel, array $payload): array
    {
        if (!in_array($channel, ['messenger', 'instagram', 'facebook_lead_ads'], true)
            || empty($payload['entry']) || !is_array($payload['entry'])) {
            return [$payload];
        }

        $items = [];
        foreach ($payload['entry'] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (!empty($entry['messaging']) && is_array($entry['messaging'])) {
                foreach ($entry['messaging'] as $msgItem) {
                    $singleEntry = $entry;
                    unset($singleEntry['changes']);
                    $singleEntry['messaging'] = [$msgItem];
                    $items[] = array_merge($payload, ['entry' => [$singleEntry]]);
                }
            }
            if (!empty($entry['changes']) && is_array($entry['changes'])) {
                foreach ($entry['changes'] as $changeItem) {
                    $singleEntry = $entry;
                    unset($singleEntry['messaging']);
                    $singleEntry['changes'] = [$changeItem];
                    $items[] = array_merge($payload, ['entry' => [$singleEntry]]);
                }
            }
        }

        return count($items) > 1 ? $items : [$payload];
    }

    private function resolveExternalEventId(Request $request, string $channel, array $payload): string
    {
        $allowIdempotencyHeader = in_array($channel, ['website', 'woocommerce'], true);
        $explicit = $payload['external_event_id']
            ?? $payload['id']
            ?? ($allowIdempotencyHeader ? $request->header('Idempotency-Key') : null);

        if (!empty($explicit)) {
            return (string) $explicit;
        }

        if (in_array($channel, ['messenger', 'instagram'], true) && !empty($payload['entry']) && is_array($payload['entry'])) {
            $entries = $payload['entry'];
            if (count($entries) === 1 && !empty($entries[0]['messaging']) && is_array($entries[0]['messaging'])) {
                $messaging = $entries[0]['messaging'];
                if (count($messaging) === 1) {
                    $event = $messaging[0];
                    $mid = $event['message']['mid'] ?? $event['postback']['mid'] ?? null;
                    if (!empty($mid)) {
                        return (string) $mid;
                    }
                    if (!empty($event['postback']) && !empty($event['sender']['id'])) {
                        $ts = (string) ($event['timestamp'] ?? $entries[0]['time'] ?? '');
                        return 'postback:' . $event['sender']['id'] . ':' . $ts . ':' . substr(hash('sha256', (string) json_encode($event['postback'])), 0, 16);
                    }
                }
            }
            if (count($entries) === 1 && !empty($entries[0]['changes']) && is_array($entries[0]['changes'])) {
                $changes = $entries[0]['changes'];
                if (count($changes) === 1 && in_array($changes[0]['field'] ?? '', ['messages', 'messaging_postbacks'], true)) {
                    $val = $changes[0]['value'] ?? [];
                    $mid = $val['message']['mid'] ?? $val['postback']['mid'] ?? null;
                    if (!empty($mid)) {
                        return (string) $mid;
                    }
                }
            }
        }

        if ($channel === 'facebook_lead_ads' && !empty($payload['entry']) && is_array($payload['entry'])) {
            $entries = $payload['entry'];
            if (count($entries) === 1 && !empty($entries[0]['changes']) && is_array($entries[0]['changes'])) {
                $changes = $entries[0]['changes'];
                if (count($changes) === 1 && ($changes[0]['field'] ?? '') === 'leadgen' && !empty($changes[0]['value']['leadgen_id'])) {
                    return 'leadgen_' . (string) $changes[0]['value']['leadgen_id'];
                }
            }
        }

        return hash('sha256', (string) json_encode($payload) ?: (string) $request->getContent());
    }

    private function isLeadgenPayload(array $payload): bool
    {
        if (!in_array($payload['object'] ?? '', ['page', 'instagram'], true) || empty($payload['entry']) || !is_array($payload['entry'])) {
            return false;
        }

        foreach ($payload['entry'] as $entry) {
            if (!empty($entry['messaging'])) {
                return false;
            }
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') === 'leadgen') {
                    return true;
                }
            }
        }

        return false;
    }

    private function resolveEventType(string $channel, array $payload): string
    {
        if (!empty($payload['event_type'])) {
            return (string) $payload['event_type'];
        }

        if ($channel === 'facebook_lead_ads' && $this->isLeadgenPayload($payload)) {
            return 'facebook_lead_ads.leadgen';
        }

        if (in_array($channel, ['messenger', 'instagram'], true) && !empty($payload['entry'][0]['messaging'][0])) {
            $item = $payload['entry'][0]['messaging'][0];
            if (!empty($item['postback'])) {
                return $channel . '.postback';
            }
            if (!empty($item['message'])) {
                return $channel . '.message';
            }
            if (!empty($item['delivery'])) {
                return $channel . '.delivery';
            }
            if (!empty($item['read'])) {
                return $channel . '.read';
            }
        }
        if (in_array($channel, ['messenger', 'instagram'], true) && !empty($payload['entry'][0]['changes'][0])) {
            $ch = $payload['entry'][0]['changes'][0];
            if (($ch['field'] ?? '') === 'messages' && !empty($ch['value']['message'])) {
                return $channel . '.message';
            }
            if (($ch['field'] ?? '') === 'messaging_postbacks' && !empty($ch['value']['postback'])) {
                return $channel . '.postback';
            }
        }

        return $channel . '.event';
    }

    private function verifySignature(Request $request, string $channel): bool
    {
        $rawBody = (string) $request->getContent();

        if (in_array($channel, ['whatsapp', 'instagram', 'facebook_lead_ads', 'messenger'], true)) {
            $appSecret = (string) config('services.meta.app_secret', '');
            $sigHeader = (string) $request->header('X-Hub-Signature-256', '');
            if ($appSecret === '' || !str_starts_with($sigHeader, 'sha256=')) {
                return false;
            }
            $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);
            return hash_equals($expected, $sigHeader);
        }

        // Website / WooCommerce bridge uses HMAC-SHA256 header signed with configured bridge secret.
        $bridgeSecret = (string) config('services.bridge.hmac_secret', '');
        $sigHeader = (string) $request->header('X-CuraNutra-Signature', '');
        if ($bridgeSecret === '' || $sigHeader === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $bridgeSecret);
        return hash_equals($expected, $sigHeader);
    }
}
