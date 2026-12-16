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
        $webhooks = WebhookEvent::query()->latest('id')->limit(50)->get();
        $outbox = Outbox::query()->latest('id')->limit(50)->get();
        $aiRuns = AiRun::query()->latest('id')->limit(50)->get();
        $audits = AuditLog::query()->latest('id')->limit(100)->get();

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

        $dbName = DB::connection()->getDatabaseName();
        $tables = array_values(array_filter(
            Schema::getTableListing(),
            static fn (string $table): bool => str_starts_with(last(explode('.', $table)), 'cn_')
        ));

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
        WebhookEvent::query()->whereKey($id)->update([
            'status' => 'queued',
            'next_attempt_at' => now(),
            'locked_by' => null,
            'locked_at' => null,
            'lease_expires_at' => null,
        ]);

        AuditService::log('user', $request->user()->id, 'ops.webhook_requeued', 'webhook_event', $id);
        return redirect()->route('crm.operations.index', ['tab' => 'webhooks'])->with('success', 'Webhook event queued for replay.');
    }
}
