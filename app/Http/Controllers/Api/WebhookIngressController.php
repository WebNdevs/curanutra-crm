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
    private const ALLOWED_CHANNELS = ['whatsapp', 'instagram', 'facebook_lead_ads', 'website', 'woocommerce'];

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

        $externalId = (string) ($payload['external_event_id']
            ?? $payload['id']
            ?? $request->header('Idempotency-Key')
            ?? hash('sha256', (string) $request->getContent()));

        $eventType = (string) ($payload['event_type'] ?? ($channel . '.event'));
        $result = $ingestion->ingest($channel, Str::limit($externalId, 190, ''), $eventType, $payload);

        return response()->json([
            'accepted' => true,
            'duplicate' => $result['duplicate'],
            'internal_event_id' => $result['event']->id,
        ], $result['duplicate'] ? 200 : 202);
    }

    private function verifySignature(Request $request, string $channel): bool
    {
        $rawBody = (string) $request->getContent();

        if (in_array($channel, ['whatsapp', 'instagram', 'facebook_lead_ads'], true)) {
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
