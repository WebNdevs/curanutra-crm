<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Models\AuditLog;
use App\Models\Outbox;
use App\Models\WebhookEvent;
use App\Services\AuditService;
use App\Services\OperationsScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OperationsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = (string) $request->query('tab', 'health');

        $webhooks = $tab === 'webhooks'
            ? OperationsScopeService::applyWebhookScope(
                WebhookEvent::query()->select(['id', 'provider', 'event_type', 'external_event_id', 'status', 'received_at']),
                $user
            )->latest('id')->paginate(20)->withQueryString()
            : null;

        $outbox = $tab === 'outbox'
            ? OperationsScopeService::applyOutboxScope(
                Outbox::query()->select(['id', 'event_type', 'aggregate_type', 'aggregate_id', 'status', 'attempts', 'created_at']),
                $user
            )->latest('id')->paginate(20)->withQueryString()
            : null;

        $aiRuns = $tab === 'ai_runs'
            ? OperationsScopeService::applyAiRunScope(
                AiRun::query()->select(['id', 'conversation_id', 'model', 'detected_language', 'intent', 'confidence', 'decision', 'created_at']),
                $user
            )->latest('id')->paginate(20)->withQueryString()
            : null;

        $audits = $tab === 'audit'
            ? OperationsScopeService::applyAuditScope(
                AuditLog::query()->select(['id', 'actor_type', 'actor_id', 'action', 'entity_type', 'entity_id', 'metadata_redacted_json', 'created_at']),
                $user
            )->latest('id')->paginate(25)->withQueryString()
            : null;

        $isAnalyst = $user->hasRole('analyst');

        if ($isAnalyst && $audits) {
            $audits->getCollection()->transform(function (AuditLog $a) {
                $a->metadata_redacted_json = $this->formatPayloadForDisplay($a->metadata_redacted_json, true);
                return $a;
            });
        }

        $selectedEventId = (int) $request->query('event_id', 0);
        $selectedWebhook = ($tab === 'webhooks' && $selectedEventId > 0)
            ? WebhookEvent::query()->find($selectedEventId)
            : null;
        if ($selectedWebhook && !OperationsScopeService::canAccessWebhook($user, $selectedWebhook)) {
            abort(403);
        }
        $selectedWebhookPayload = $selectedWebhook
            ? $this->formatPayloadForDisplay($selectedWebhook->payload_redacted, $isAnalyst)
            : null;

        $selectedOutboxId = (int) $request->query('outbox_id', 0);
        $selectedOutbox = ($tab === 'outbox' && $selectedOutboxId > 0)
            ? Outbox::query()->find($selectedOutboxId)
            : null;
        if ($selectedOutbox && !OperationsScopeService::canAccessOutbox($user, $selectedOutbox)) {
            abort(403);
        }
        $selectedOutboxPayload = $selectedOutbox
            ? $this->formatPayloadForDisplay($selectedOutbox->payload_json, $isAnalyst)
            : null;

        $dbName = null;
        $tables = [];
        if ($tab === 'health' && $user->hasRole('admin')) {
            $dbName = DB::connection()->getDatabaseName();
            $tables = array_values(array_filter(
                Schema::getTableListing(),
                static fn (string $table): bool => str_starts_with(last(explode('.', $table)), 'cn_')
            ));
        }

        return view('crm.operations.index', compact(
            'tab',
            'webhooks',
            'outbox',
            'aiRuns',
            'audits',
            'selectedWebhook',
            'selectedWebhookPayload',
            'selectedOutbox',
            'selectedOutboxPayload',
            'dbName',
            'tables'
        ));
    }

    private function formatPayloadForDisplay(?string $rawJson, bool $maskPii = false): string
    {
        if ($rawJson === null || trim($rawJson) === '') {
            return '{}';
        }

        $decoded = json_decode($rawJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $maskPii ? '[REDACTED FOR ANALYST]' : $rawJson;
        }

        $redacted = AuditService::redactRecursive($decoded);
        if ($maskPii && is_array($redacted)) {
            $redacted = $this->maskPiiRecursive($redacted);
        }

        return (string) json_encode($redacted, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function maskPiiRecursive(array $data): array
    {
        $piiPattern = '/(phone|mobile|email|address|display_name|first_name|last_name|full_name|body|text|name|wa_id|^from$)/i';
        foreach ($data as $key => $val) {
            if (is_string($key) && preg_match($piiPattern, $key) && is_scalar($val) && (string) $val !== '') {
                $data[$key] = '***MASKED***';
            } elseif ($key === 'field_data' && is_array($val)) {
                $data[$key] = array_map(function ($entry) {
                    if (is_array($entry) && isset($entry['values']) && is_array($entry['values'])) {
                        $entry['values'] = array_map(static fn () => '***MASKED***', $entry['values']);
                    }
                    return $entry;
                }, $val);
            } elseif (is_array($val)) {
                $data[$key] = $this->maskPiiRecursive($val);
            }
        }

        return $data;
    }

    public function requeueOutbox(Request $request, int $id): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $outbox = Outbox::query()->findOrFail($id);
        if (!OperationsScopeService::canAccessOutbox($request->user(), $outbox)) {
            abort(403);
        }
        if ($outbox->status === 'published') {
            return redirect()->route('crm.operations.index', ['tab' => 'outbox'])
                ->with('error', 'Already-published outbox items cannot be re-sent directly. Use Webhook Replay on the original event if needed.');
        }

        $outbox->update([
            'status' => 'pending',
            'attempts' => 0,
            'last_error_code' => null,
            'next_attempt_at' => now(),
            'locked_by' => null,
            'locked_at' => null,
            'lease_expires_at' => null,
        ]);

        AuditService::log('user', $request->user()->id, 'ops.outbox_requeued', 'outbox', $id);
        return redirect()->route('crm.operations.index', ['tab' => 'outbox'])->with('success', 'Outbox item requeued.');
    }

    public function requeueWebhook(Request $request, int $id): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $event = WebhookEvent::query()->findOrFail($id);
        if (!OperationsScopeService::canAccessWebhook($request->user(), $event)) {
            abort(403);
        }
        $event->update([
            'status' => 'received',
            'attempts' => 0,
            'last_error_code' => null,
            'next_attempt_at' => now(),
            'locked_by' => null,
            'locked_at' => null,
            'lease_expires_at' => null,
        ]);

        $outbox = Outbox::query()
            ->where('aggregate_type', 'webhook_event')
            ->where('aggregate_id', $event->id)
            ->latest('id')
            ->first();

        if ($outbox) {
            $outbox->update([
                'status' => 'pending',
                'attempts' => 0,
                'last_error_code' => null,
                'next_attempt_at' => now(),
                'locked_by' => null,
                'locked_at' => null,
                'lease_expires_at' => null,
            ]);
        } else {
            $outboxEventType = match ($event->provider) {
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
                    'provider' => $event->provider,
                    'event_type' => $event->event_type,
                ]),
                'status' => 'pending',
                'idempotency_key' => 'wh-replay-' . $event->id . '-' . Str::uuid()->toString(),
            ]);
        }

        AuditService::log('user', $request->user()->id, 'ops.webhook_requeued', 'webhook_event', $id);
        return redirect()->route('crm.operations.index', ['tab' => 'webhooks'])->with('success', 'Webhook event queued for replay.');
    }
}
