@extends('layouts.app', ['title' => 'Operations Centre — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-4">Operations Centre</h1>

<div class="flex flex-wrap gap-2 border-b pb-3 mb-6 text-sm">
    @foreach(['health' => 'DB & System Health', 'webhooks' => 'Webhook Inbox', 'outbox' => 'Outbox Queue', 'ai_runs' => 'AI Runs', 'audit' => 'Audit Log'] as $slug => $label)
        <a href="{{ route('crm.operations.index', ['tab' => $slug]) }}" class="px-3.5 py-1.5 rounded-md {{ $tab === $slug ? 'bg-emerald-800 text-white font-medium' : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-50' }}">{{ $label }}</a>
    @endforeach
</div>

@if($tab === 'webhooks')
    @if(!empty($selectedWebhook))
        <div class="bg-white rounded-lg border border-emerald-300 p-5 mb-5 text-sm">
            <div class="flex items-center justify-between gap-3 pb-3 border-b mb-3">
                <h2 class="text-base font-semibold text-slate-900">Webhook Event #{{ $selectedWebhook->id }} — Full Details</h2>
                <a href="{{ route('crm.operations.index', ['tab' => 'webhooks', 'page' => request('page')]) }}" class="rounded border border-slate-300 px-2.5 py-1 text-xs hover:bg-slate-50">Close</a>
            </div>
            <dl class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 text-xs mb-3">
                <div><dt class="text-slate-600">Provider</dt><dd class="font-medium mt-0.5">{{ $selectedWebhook->provider }}</dd></div>
                <div><dt class="text-slate-600">Event Type</dt><dd class="font-mono mt-0.5 break-all">{{ $selectedWebhook->event_type }}</dd></div>
                <div><dt class="text-slate-600">Status</dt><dd class="font-semibold uppercase mt-0.5">{{ $selectedWebhook->status }}</dd></div>
                <div><dt class="text-slate-600">Attempts</dt><dd class="mt-0.5">{{ $selectedWebhook->attempts }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-600">External ID</dt><dd class="font-mono break-all mt-0.5">{{ $selectedWebhook->external_event_id }}</dd></div>
                <div><dt class="text-slate-600">Received</dt><dd class="mt-0.5">{{ \App\Support\DisplayTime::format($selectedWebhook->received_at) ?: '—' }}</dd></div>
                <div><dt class="text-slate-600">Processed</dt><dd class="mt-0.5">{{ \App\Support\DisplayTime::format($selectedWebhook->processed_at) ?: '—' }}</dd></div>
                <div><dt class="text-slate-600">Next Attempt</dt><dd class="mt-0.5">{{ \App\Support\DisplayTime::format($selectedWebhook->next_attempt_at) ?: '—' }}</dd></div>
                <div><dt class="text-slate-600">Last Error</dt><dd class="font-mono text-red-700 mt-0.5">{{ $selectedWebhook->last_error_code ?: '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-600">Payload Hash</dt><dd class="font-mono break-all text-slate-600 mt-0.5">{{ $selectedWebhook->payload_hash }}</dd></div>
            </dl>
            <div class="text-xs font-semibold text-slate-600 mb-1">Payload (Redacted JSON)</div>
            <pre class="rounded bg-slate-900 text-slate-100 p-3 text-xs overflow-x-auto max-h-96">{{ $selectedWebhookPayload }}</pre>
        </div>
    @endif
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <table class="w-full text-xs responsive-stack-table">
            <thead class="border-b text-left">
                <tr>
                    <th class="px-3 py-2.5">ID</th>
                    <th class="px-3 py-2.5">Provider</th>
                    <th class="px-3 py-2.5">Event Type</th>
                    <th class="px-3 py-2.5">External ID</th>
                    <th class="px-3 py-2.5">Status</th>
                    <th class="px-3 py-2.5">Received</th>
                    <th class="px-3 py-2.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($webhooks as $w)
                    <tr class="border-b last:border-0 {{ $selectedWebhook && $selectedWebhook->id === $w->id ? 'bg-emerald-50' : '' }}">
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="ID"><a href="{{ route('crm.operations.index', ['tab' => 'webhooks', 'event_id' => $w->id, 'page' => request('page')]) }}" class="font-medium text-emerald-800 hover:underline">#{{ $w->id }}</a></td>
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="Provider">{{ $w->provider }}</td>
                        <td class="px-3 py-2.5 font-mono whitespace-nowrap" data-label="Event Type"><a href="{{ route('crm.operations.index', ['tab' => 'webhooks', 'event_id' => $w->id, 'page' => request('page')]) }}" class="hover:underline">{{ $w->event_type }}</a></td>
                        <td class="px-3 py-2.5 font-mono max-w-[180px] truncate" data-label="External ID" title="{{ $w->external_event_id }}">{{ $w->external_event_id }}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="Status"><span class="px-2 py-0.5 rounded bg-slate-100 font-semibold uppercase text-[11px]">{{ $w->status }}</span></td>
                        <td class="px-3 py-2.5 whitespace-nowrap text-slate-600" data-label="Received">{{ \App\Support\DisplayTime::format($w->received_at) }}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                            <div class="inline-flex flex-wrap items-center gap-1.5">
                                <a href="{{ route('crm.operations.index', ['tab' => 'webhooks', 'event_id' => $w->id, 'page' => request('page')]) }}" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs hover:bg-slate-50">Details</a>
                                @if(!auth()->user()->hasRole('analyst'))
                                <form method="post" action="{{ route('crm.operations.webhooks.requeue', $w->id) }}" data-confirm="Replay webhook event #{{ $w->id }}?" data-confirm-label="Replay">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs hover:bg-slate-50 cursor-pointer">Replay</button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-600">No webhook events yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $webhooks->links() }}</div>
@elseif($tab === 'outbox')
    @if(!empty($selectedOutbox))
        <div class="bg-white rounded-lg border border-emerald-300 p-5 mb-5 text-sm">
            <div class="flex items-center justify-between gap-3 pb-3 border-b mb-3">
                <h2 class="text-base font-semibold text-slate-900">Outbox Item #{{ $selectedOutbox->id }} — Full Details</h2>
                <a href="{{ route('crm.operations.index', ['tab' => 'outbox', 'page' => request('page')]) }}" class="rounded border border-slate-300 px-2.5 py-1 text-xs hover:bg-slate-50">Close</a>
            </div>
            <dl class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 text-xs mb-3">
                <div><dt class="text-slate-600">Event Type</dt><dd class="font-mono mt-0.5 break-all">{{ $selectedOutbox->event_type }}</dd></div>
                <div><dt class="text-slate-600">Aggregate</dt><dd class="mt-0.5">{{ $selectedOutbox->aggregate_type }} #{{ $selectedOutbox->aggregate_id }}</dd></div>
                <div><dt class="text-slate-600">Status</dt><dd class="font-semibold uppercase mt-0.5">{{ $selectedOutbox->status }}</dd></div>
                <div><dt class="text-slate-600">Attempts</dt><dd class="mt-0.5">{{ $selectedOutbox->attempts }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-600">Idempotency Key</dt><dd class="font-mono break-all mt-0.5">{{ $selectedOutbox->idempotency_key }}</dd></div>
                <div><dt class="text-slate-600">Created</dt><dd class="mt-0.5">{{ \App\Support\DisplayTime::format($selectedOutbox->created_at) ?: '—' }}</dd></div>
                <div><dt class="text-slate-600">Next Attempt</dt><dd class="mt-0.5">{{ \App\Support\DisplayTime::format($selectedOutbox->next_attempt_at) ?: '—' }}</dd></div>
                <div><dt class="text-slate-600">Locked By</dt><dd class="font-mono mt-0.5">{{ $selectedOutbox->locked_by ?: '—' }}</dd></div>
                <div class="sm:col-span-3"><dt class="text-slate-600">Last Error</dt><dd class="font-mono text-red-700 mt-0.5">{{ $selectedOutbox->last_error_code ?: '—' }}</dd></div>
            </dl>
            <div class="text-xs font-semibold text-slate-600 mb-1">Payload (Redacted JSON)</div>
            <pre class="rounded bg-slate-900 text-slate-100 p-3 text-xs overflow-x-auto max-h-96">{{ $selectedOutboxPayload }}</pre>
        </div>
    @endif
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <table class="w-full text-xs responsive-stack-table">
            <thead class="border-b text-left">
                <tr>
                    <th class="px-3 py-2.5">ID</th>
                    <th class="px-3 py-2.5">Event</th>
                    <th class="px-3 py-2.5">Aggregate</th>
                    <th class="px-3 py-2.5">Status</th>
                    <th class="px-3 py-2.5">Attempts</th>
                    <th class="px-3 py-2.5">Created</th>
                    <th class="px-3 py-2.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($outbox as $o)
                    <tr class="border-b last:border-0 {{ $selectedOutbox && $selectedOutbox->id === $o->id ? 'bg-emerald-50' : '' }}">
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="ID"><a href="{{ route('crm.operations.index', ['tab' => 'outbox', 'outbox_id' => $o->id, 'page' => request('page')]) }}" class="font-medium text-emerald-800 hover:underline">#{{ $o->id }}</a></td>
                        <td class="px-3 py-2.5 font-mono max-w-[200px] truncate" data-label="Event" title="{{ $o->event_type }}"><a href="{{ route('crm.operations.index', ['tab' => 'outbox', 'outbox_id' => $o->id, 'page' => request('page')]) }}" class="hover:underline">{{ $o->event_type }}</a></td>
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="Aggregate">{{ $o->aggregate_type }} #{{ $o->aggregate_id }}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="Status"><span class="px-2 py-0.5 rounded bg-slate-100 font-semibold uppercase text-[11px]">{{ $o->status }}</span></td>
                        <td class="px-3 py-2.5 whitespace-nowrap" data-label="Attempts">{{ $o->attempts }}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap text-slate-600" data-label="Created">{{ \App\Support\DisplayTime::format($o->created_at) }}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                            <div class="inline-flex flex-wrap items-center gap-1.5">
                                <a href="{{ route('crm.operations.index', ['tab' => 'outbox', 'outbox_id' => $o->id, 'page' => request('page')]) }}" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs hover:bg-slate-50">Details</a>
                                @if($o->status !== 'published' && !auth()->user()->hasRole('analyst'))
                                <form method="post" action="{{ route('crm.operations.outbox.requeue', $o->id) }}" data-confirm="Requeue outbox item #{{ $o->id }}?" data-confirm-label="Requeue">@csrf<button type="submit" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs hover:bg-slate-50 cursor-pointer">Requeue</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-500">No outbox items queued yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $outbox->links() }}</div>
@elseif($tab === 'ai_runs')
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <table class="w-full text-xs responsive-stack-table">
            <thead class="border-b text-left"><tr><th class="px-3 py-2.5">ID</th><th class="px-3 py-2.5">Conv</th><th class="px-3 py-2.5">Model</th><th class="px-3 py-2.5">Lang / Intent</th><th class="px-3 py-2.5">Confidence</th><th class="px-3 py-2.5">Decision</th><th class="px-3 py-2.5">Created</th></tr></thead>
            <tbody>
                @forelse($aiRuns as $r)
                    <tr class="border-b last:border-0"><td class="px-3 py-2.5 whitespace-nowrap" data-label="ID">#{{ $r->id }}</td><td class="px-3 py-2.5 whitespace-nowrap" data-label="Conversation">#{{ $r->conversation_id }}</td><td class="px-3 py-2.5 font-mono whitespace-nowrap" data-label="Model">{{ $r->model }}</td><td class="px-3 py-2.5 whitespace-nowrap" data-label="Lang / Intent">{{ $r->detected_language }} / {{ $r->intent }}</td><td class="px-3 py-2.5 whitespace-nowrap" data-label="Confidence">{{ $r->confidence }}</td><td class="px-3 py-2.5 whitespace-nowrap" data-label="Decision"><span class="px-2 py-0.5 rounded bg-slate-100 font-semibold uppercase text-[11px]">{{ $r->decision }}</span></td><td class="px-3 py-2.5 whitespace-nowrap text-slate-600" data-label="Created">{{ \App\Support\DisplayTime::format($r->created_at) }}</td></tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-500">No AI runs recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $aiRuns->links() }}</div>
@elseif($tab === 'audit')
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <table class="w-full text-xs responsive-stack-table">
            <thead class="border-b text-left"><tr><th class="px-3 py-2.5">ID</th><th class="px-3 py-2.5">Actor</th><th class="px-3 py-2.5">Action</th><th class="px-3 py-2.5">Entity</th><th class="px-3 py-2.5">Metadata (Redacted)</th><th class="px-3 py-2.5">Timestamp</th></tr></thead>
            <tbody>
                @forelse($audits as $a)
                    <tr class="border-b last:border-0"><td class="px-3 py-2.5 whitespace-nowrap" data-label="ID">#{{ $a->id }}</td><td class="px-3 py-2.5 whitespace-nowrap" data-label="Actor">{{ $a->actor_type }} {{ $a->actor_id ? '#' . $a->actor_id : '' }}</td><td class="px-3 py-2.5 font-mono whitespace-nowrap" data-label="Action">{{ $a->action }}</td><td class="px-3 py-2.5 whitespace-nowrap" data-label="Entity">{{ $a->entity_type }} {{ $a->entity_id ? '#' . $a->entity_id : '' }}</td><td class="px-3 py-2.5 font-mono max-w-[240px] truncate" data-label="Metadata" title="{{ $a->metadata_redacted_json }}">{{ $a->metadata_redacted_json }}</td><td class="px-3 py-2.5 whitespace-nowrap text-slate-600" data-label="Timestamp">{{ \App\Support\DisplayTime::format($a->created_at) }}</td></tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center text-slate-500">No audit entries yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $audits->links() }}</div>
@else
    <div class="bg-white rounded-xl border border-emerald-200 p-5 mb-6 text-sm overflow-hidden">
        <h2 class="text-base font-semibold mb-2">Isolated Database & Environment</h2>
        @if(auth()->user()->hasRole('admin'))
            <div class="break-words">Active Database: <code class="font-mono bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded break-all inline-block max-w-full mt-1 sm:mt-0">{{ $dbName }}</code> (completely separate from WordPress)</div>
            <div class="mt-2">CRM Tables Present: <strong>{{ count($tables) }}</strong></div>
        @else
            <div class="text-slate-700">CRM storage is active and team-scoped monitoring is enforced for your team (#{{ auth()->user()->team_id }}).</div>
        @endif
    </div>
@endif
@endsection
