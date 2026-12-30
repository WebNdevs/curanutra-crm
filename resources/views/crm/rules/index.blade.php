@extends('layouts.app', ['title' => 'Follow-up Rules — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">Follow-up Rules Engine</h1>

<div class="bg-white rounded-lg border border-slate-200 p-5 mb-6">
    <h2 class="text-base font-semibold mb-3">Create Consent-Aware Follow-up Rule (Starts Disabled)</h2>
    <form method="post" action="{{ route('crm.rules.store') }}" class="flex flex-wrap gap-2 text-sm">
        @csrf
        <input type="text" name="name" value="{{ old('name') }}" aria-label="Rule name" placeholder="Rule Name (e.g. 2hr Gentle Check-in)" required class="rounded border border-slate-300 px-3 py-1.5 flex-1 min-w-44">
        <select name="trigger_type" aria-label="Trigger type" class="rounded border border-slate-300 px-3 py-1.5 w-full sm:w-auto">
            <option value="no_reply_after_interval" @selected(old('trigger_type') === 'no_reply_after_interval')>No Reply After Interval</option>
            <option value="lead_created" @selected(old('trigger_type') === 'lead_created')>Lead Created</option>
            <option value="callback_requested" @selected(old('trigger_type') === 'callback_requested')>Callback Requested</option>
            <option value="manual_task" @selected(old('trigger_type') === 'manual_task')>Manual Task</option>
        </select>
        <input type="number" name="delay_minutes" value="{{ old('delay_minutes', 120) }}" min="1" aria-label="Delay in minutes" class="rounded border border-slate-300 px-3 py-1.5 w-24" title="Delay Minutes">
        <select name="channel" aria-label="Channel" class="rounded border border-slate-300 px-3 py-1.5 w-full sm:w-auto">
            <option value="whatsapp" @selected(old('channel') === 'whatsapp')>WhatsApp</option>
            <option value="instagram" @selected(old('channel') === 'instagram')>Instagram</option>
            <option value="messenger" @selected(old('channel') === 'messenger')>Messenger</option>
        </select>
        <select name="content_mode" aria-label="Content mode" class="rounded border border-slate-300 px-3 py-1.5 w-full sm:w-auto">
            <option value="approved_template" @selected(old('content_mode') === 'approved_template')>Approved Template</option>
            <option value="approved_snippet" @selected(old('content_mode') === 'approved_snippet')>Approved Snippet</option>
            <option value="ai_grounded_draft" @selected(old('content_mode') === 'ai_grounded_draft')>AI Grounded Draft</option>
        </select>
        <input type="text" name="content_ref" value="{{ old('content_ref') }}" aria-label="Template or snippet ID" placeholder="Template / Snippet ID" class="rounded border border-slate-300 px-3 py-1.5 w-full sm:w-auto">
        <input type="number" name="max_attempts" value="{{ old('max_attempts', 1) }}" min="1" max="10" aria-label="Max attempts" class="rounded border border-slate-300 px-3 py-1.5 w-20" title="Max Attempts">
        <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-1.5 font-medium cursor-pointer w-full sm:w-auto">Create Rule</button>
    </form>
</div>

<div class="bg-white rounded-xl border border-emerald-200 overflow-hidden mb-6">
    <div class="px-5 py-3 border-b border-emerald-100 bg-[#F7FCEE] font-semibold text-sm text-emerald-950">Configured Rules</div>
    <table class="w-full text-sm responsive-stack-table">
        <thead class="border-b text-left">
            <tr><th class="p-3">ID / Ver</th><th class="p-3">Name</th><th class="p-3">Trigger</th><th class="p-3">Delay</th><th class="p-3">Channel / Mode</th><th class="p-3">Status</th><th class="p-3"></th></tr>
        </thead>
        <tbody>
            @forelse($rules as $r)
                <tr class="border-b last:border-0">
                    <td class="p-3" data-label="Rule ID">#{{ $r->id }} (v{{ $r->rule_version }})</td>
                    <td class="p-3 font-medium" data-label="Name">{{ $r->name }}</td>
                    <td class="p-3 font-mono text-xs" data-label="Trigger">{{ $r->trigger_type }}</td>
                    <td class="p-3" data-label="Delay">{{ round($r->delay_seconds / 60) }} min</td>
                    <td class="p-3" data-label="Channel / Mode">{{ $r->channel }} / {{ $r->content_mode }}</td>
                    <td class="p-3" data-label="Status"><span class="px-2 py-0.5 rounded text-xs font-semibold {{ $r->enabled ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-200 text-slate-700' }}">{{ $r->enabled ? 'Enabled' : 'Disabled' }}</span></td>
                    <td class="p-3 text-right">
                        <form method="post" action="{{ route('crm.rules.toggle', $r->id) }}">
                            @csrf
                            <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-medium hover:bg-slate-50 cursor-pointer">{{ $r->enabled ? 'Disable' : 'Enable' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-5 text-center text-slate-500">No rules created yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
    <div class="px-5 py-3 border-b border-emerald-100 bg-[#F7FCEE] font-semibold text-sm text-emerald-950">Scheduled & Recent Jobs</div>
    <table class="w-full text-sm responsive-stack-table">
        <thead class="border-b text-left">
            <tr><th class="p-3">Job</th><th class="p-3">Rule</th><th class="p-3">Lead</th><th class="p-3">Status</th><th class="p-3">Due At (IST)</th></tr>
        </thead>
        <tbody>
            @forelse($jobs as $j)
                <tr class="border-b last:border-0"><td class="p-3" data-label="Job">#{{ $j->id }}</td><td class="p-3" data-label="Rule">#{{ $j->rule_id }}</td><td class="p-3" data-label="Lead">#{{ $j->lead_id }}</td><td class="p-3" data-label="Status">{{ $j->status }}</td><td class="p-3" data-label="Due At (IST)">{{ \App\Support\DisplayTime::format($j->due_at) }}</td></tr>
            @empty
                <tr><td colspan="5" class="p-5 text-center text-slate-500">No follow-up jobs queued.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
