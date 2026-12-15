@extends('layouts.app', ['title' => 'Operations Centre — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-4">Operations Centre</h1>

<div class="flex flex-wrap gap-2 border-b pb-3 mb-6 text-sm">
    @foreach(['health' => 'DB & System Health', 'webhooks' => 'Webhook Inbox', 'outbox' => 'Outbox Queue', 'ai_runs' => 'AI Runs', 'audit' => 'Audit Log'] as $slug => $label)
        <a href="{{ route('crm.operations.index', ['tab' => $slug]) }}" class="px-3.5 py-1.5 rounded-md {{ $tab === $slug ? 'bg-emerald-800 text-white font-medium' : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-50' }}">{{ $label }}</a>
    @endforeach
</div>

@if($tab === 'webhooks')
    <div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left"><tr><th class="p-3">ID</th><th class="p-3">Provider</th><th class="p-3">Event Type</th><th class="p-3">External ID</th><th class="p-3">Status</th><th class="p-3">Received</th><th class="p-3"></th></tr></thead>
            <tbody>
                @forelse($webhooks as $w)
                    <tr class="border-b last:border-0">
                        <td class="p-3">#{{ $w->id }}</td><td class="p-3">{{ $w->provider }}</td><td class="p-3 font-mono text-xs">{{ $w->event_type }}</td><td class="p-3 font-mono text-xs">{{ $w->external_event_id }}</td><td class="p-3">{{ $w->status }}</td><td class="p-3 text-xs">{{ \App\Support\DisplayTime::format($w->received_at) }}</td>
                        <td class="p-3 text-right"><form method="post" action="{{ route('crm.operations.webhooks.requeue', $w->id) }}">@csrf<button type="submit" class="rounded border px-2 py-1 text-xs cursor-pointer">Replay</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-500">No webhook events yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@elseif($tab === 'outbox')
    <div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left"><tr><th class="p-3">ID</th><th class="p-3">Event</th><th class="p-3">Aggregate</th><th class="p-3">Status</th><th class="p-3">Attempts</th><th class="p-3">Created</th><th class="p-3"></th></tr></thead>
            <tbody>
                @forelse($outbox as $o)
                    <tr class="border-b last:border-0">
                        <td class="p-3">#{{ $o->id }}</td><td class="p-3 font-mono text-xs">{{ $o->event_type }}</td><td class="p-3">{{ $o->aggregate_type }} #{{ $o->aggregate_id }}</td><td class="p-3">{{ $o->status }}</td><td class="p-3">{{ $o->attempts }}</td><td class="p-3 text-xs">{{ \App\Support\DisplayTime::format($o->created_at) }}</td>
                        <td class="p-3 text-right">
                            @if($o->status !== 'published')
                            <form method="post" action="{{ route('crm.operations.outbox.requeue', $o->id) }}">@csrf<button type="submit" class="rounded border px-2 py-1 text-xs cursor-pointer">Requeue</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-500">No outbox items queued yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@elseif($tab === 'ai_runs')
    <div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left"><tr><th class="p-3">ID</th><th class="p-3">Conv</th><th class="p-3">Model</th><th class="p-3">Lang / Intent</th><th class="p-3">Confidence</th><th class="p-3">Decision</th><th class="p-3">Created</th></tr></thead>
            <tbody>
                @forelse($aiRuns as $r)
                    <tr class="border-b last:border-0"><td class="p-3">#{{ $r->id }}</td><td class="p-3">#{{ $r->conversation_id }}</td><td class="p-3 font-mono text-xs">{{ $r->model }}</td><td class="p-3">{{ $r->detected_language }} / {{ $r->intent }}</td><td class="p-3">{{ $r->confidence }}</td><td class="p-3">{{ $r->decision }}</td><td class="p-3 text-xs">{{ \App\Support\DisplayTime::format($r->created_at) }}</td></tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-500">No AI runs recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@elseif($tab === 'audit')
    <div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left"><tr><th class="p-3">ID</th><th class="p-3">Actor</th><th class="p-3">Action</th><th class="p-3">Entity</th><th class="p-3">Metadata (Redacted)</th><th class="p-3">Timestamp</th></tr></thead>
            <tbody>
                @forelse($audits as $a)
                    <tr class="border-b last:border-0"><td class="p-3">#{{ $a->id }}</td><td class="p-3">{{ $a->actor_type }} {{ $a->actor_id ? '#' . $a->actor_id : '' }}</td><td class="p-3 font-mono text-xs">{{ $a->action }}</td><td class="p-3">{{ $a->entity_type }} {{ $a->entity_id ? '#' . $a->entity_id : '' }}</td><td class="p-3 font-mono text-xs">{{ $a->metadata_redacted_json }}</td><td class="p-3 text-xs">{{ \App\Support\DisplayTime::format($a->created_at) }}</td></tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center text-slate-500">No audit entries yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@else
    <div class="bg-white rounded-lg border border-slate-200 p-5 mb-6 text-sm">
        <h2 class="text-base font-semibold mb-2">Isolated Database & Environment</h2>
        <div>Active Database: <code class="font-mono bg-slate-100 px-2 py-0.5 rounded">{{ $dbName }}</code> (completely separate from WordPress)</div>
        <div class="mt-1">CRM Tables Present: <strong>{{ count($tables) }}</strong></div>
    </div>
@endif
@endsection
