<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Models\AuditLog;
use App\Models\Outbox;
use App\Models\WebhookEvent;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class OperationsController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab', 'health');

        $webhooks = $tab === 'webhooks'
            ? WebhookEvent::query()
                ->select(['id', 'provider', 'event_type', 'external_event_id', 'status', 'received_at'])
                ->latest('id')
                ->paginate(20)
                ->withQueryString()
            : null;

        $outbox = $tab === 'outbox'
            ? Outbox::query()
                ->select(['id', 'event_type', 'aggregate_type', 'aggregate_id', 'status', 'attempts', 'created_at'])
                ->latest('id')
                ->paginate(20)
                ->withQueryString()
            : null;

        $aiRuns = $tab === 'ai_runs'
            ? AiRun::query()
                ->select(['id', 'conversation_id', 'model', 'detected_language', 'intent', 'confidence', 'decision', 'created_at'])
                ->latest('id')
                ->paginate(20)
                ->withQueryString()
            : null;

        $audits = $tab === 'audit'
            ? AuditLog::query()
                ->select(['id', 'actor_type', 'actor_id', 'action', 'entity_type', 'entity_id', 'metadata_redacted_json', 'created_at'])
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
            : null;

        $selectedEventId = (int) $request->query('event_id', 0);
        $selectedWebhook = ($tab === 'webhooks' && $selectedEventId > 0)
            ? WebhookEvent::query()->find($selectedEventId)
            : null;
        $selectedWebhookPayload = $selectedWebhook
            ? $this->formatPayloadForDisplay($selectedWebhook->payload_redacted)
            : null;

        $selectedOutboxId = (int) $request->query('outbox_id', 0);
        $selectedOutbox = ($tab === 'outbox' && $selectedOutboxId > 0)
            ? Outbox::query()->find($selectedOutboxId)
            : null;
        $selectedOutboxPayload = $selectedOutbox
            ? $this->formatPayloadForDisplay($selectedOutbox->payload_json)
            : null;

        $dbName = null;
        $tables = [];
        if ($tab === 'health') {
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

    private function formatPayloadForDisplay(?string $rawJson): string
    {
        if ($rawJson === null || trim($rawJson) === '') {
            return '{}';
        }

        $decoded = json_decode($rawJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $rawJson;
        }

        $redacted = AuditService::redactRecursive($decoded);

        return (string) json_encode($redacted, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function requeueOutbox(Request $request, int $id): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        Outbox::query()->whereKey($id)->update([
            'status' => 'pending',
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
        $event->update([
            'status' => 'received',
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
                'idempotency_key' => 'wh-replay-' . $event->id . '-' . now()->timestamp,
            ]);
        }

        AuditService::log('user', $request->user()->id, 'ops.webhook_requeued', 'webhook_event', $id);
        return redirect()->route('crm.operations.index', ['tab' => 'webhooks'])->with('success', 'Webhook event queued for replay.');
    }
}
