@extends('layouts.app', ['title' => 'Follow-up Rules — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">Follow-up Rules Engine</h1>

<div class="bg-white rounded-lg border border-slate-200 p-5 mb-6">
    <h2 class="text-base font-semibold mb-3">Create Consent-Aware Follow-up Rule (Starts Disabled)</h2>
    <form method="post" action="{{ route('crm.rules.store') }}" class="flex flex-wrap gap-2 text-sm">
        @csrf
        <input type="text" name="name" placeholder="Rule Name (e.g. 2hr Gentle Check-in)" required class="rounded border border-slate-300 px-3 py-1.5 flex-1 min-w-52">
        <select name="trigger_type" class="rounded border border-slate-300 px-3 py-1.5">
            <option value="no_reply_after_interval">no_reply_after_interval</option>
            <option value="lead_created">lead_created</option>
            <option value="callback_requested">callback_requested</option>
            <option value="manual_task">manual_task</option>
        </select>
        <input type="number" name="delay_minutes" value="120" min="1" class="rounded border border-slate-300 px-3 py-1.5 w-24" title="Delay Minutes">
        <select name="channel" class="rounded border border-slate-300 px-3 py-1.5">
            <option value="whatsapp">WhatsApp</option>
            <option value="instagram">Instagram</option>
            <option value="messenger">Messenger</option>
        </select>
        <select name="content_mode" class="rounded border border-slate-300 px-3 py-1.5">
            <option value="approved_template">approved_template</option>
            <option value="approved_snippet">approved_snippet</option>
            <option value="ai_grounded_draft">ai_grounded_draft</option>
        </select>
        <input type="text" name="content_ref" placeholder="Template / Snippet ID" class="rounded border border-slate-300 px-3 py-1.5">
        <input type="number" name="max_attempts" value="1" min="1" max="5" class="rounded border border-slate-300 px-3 py-1.5 w-20" title="Max Attempts">
        <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-1.5 font-medium cursor-pointer">Create Rule</button>
    </form>
</div>

<div class="bg-white rounded-lg border border-slate-200 overflow-x-auto mb-6">
    <div class="px-5 py-3 border-b font-semibold text-sm">Configured Rules</div>
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b text-left text-slate-600">
            <tr><th class="p-3">ID / Ver</th><th class="p-3">Name</th><th class="p-3">Trigger</th><th class="p-3">Delay</th><th class="p-3">Channel / Mode</th><th class="p-3">Status</th><th class="p-3"></th></tr>
        </thead>
        <tbody>
            @forelse($rules as $r)
                <tr class="border-b last:border-0">
                    <td class="p-3">#{{ $r->id }} (v{{ $r->rule_version }})</td>
                    <td class="p-3 font-medium">{{ $r->name }}</td>
                    <td class="p-3 font-mono text-xs">{{ $r->trigger_type }}</td>
                    <td class="p-3">{{ round($r->delay_seconds / 60) }} min</td>
                    <td class="p-3">{{ $r->channel }} / {{ $r->content_mode }}</td>
                    <td class="p-3"><span class="px-2 py-0.5 rounded text-xs font-semibold {{ $r->enabled ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-200 text-slate-700' }}">{{ $r->enabled ? 'Enabled' : 'Disabled' }}</span></td>
                    <td class="p-3 text-right">
                        <form method="post" action="{{ route('crm.rules.toggle', $r->id) }}">
                            @csrf
                            <button type="submit" class="rounded border border-slate-300 px-2.5 py-1 text-xs hover:bg-slate-50 cursor-pointer">{{ $r->enabled ? 'Disable' : 'Enable' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-5 text-center text-slate-500">No rules created yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
    <div class="px-5 py-3 border-b font-semibold text-sm">Scheduled & Recent Jobs</div>
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b text-left text-slate-600">
            <tr><th class="p-3">Job</th><th class="p-3">Rule</th><th class="p-3">Lead</th><th class="p-3">Status</th><th class="p-3">Due At (IST)</th></tr>
        </thead>
        <tbody>
            @forelse($jobs as $j)
                <tr class="border-b last:border-0"><td class="p-3">#{{ $j->id }}</td><td class="p-3">#{{ $j->rule_id }}</td><td class="p-3">#{{ $j->lead_id }}</td><td class="p-3">{{ $j->status }}</td><td class="p-3">{{ \App\Support\DisplayTime::format($j->due_at) }}</td></tr>
            @empty
                <tr><td colspan="5" class="p-5 text-center text-slate-500">No follow-up jobs queued.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
