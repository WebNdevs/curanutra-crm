@extends('layouts.app', ['title' => 'Team & Routing — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">Team & Round Robin Routing</h1>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-3">Configure Agent Routing Profile</h2>
        <form method="post" action="{{ route('crm.team.profiles.store') }}" class="space-y-3 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <select name="user_id" aria-label="Staff user" required class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="">Select Staff User...</option>
                    @foreach($users as $u)
                        @if($u->role === 'analyst') @continue @endif
                        <option value="{{ $u->id }}" @selected(old('user_id') == $u->id)>{{ $u->name }} ({{ $u->role }})</option>
                    @endforeach
                </select>
                <input type="text" name="routing_group" value="{{ old('routing_group', 'default') }}" aria-label="Routing group" placeholder="Routing Group" class="rounded border border-slate-300 px-3 py-1.5">
                <input type="number" name="team_id" value="{{ old('team_id', 1) }}" min="1" aria-label="Team ID" placeholder="Team ID" class="rounded border border-slate-300 px-3 py-1.5">
                <input type="number" name="max_open_leads" value="{{ old('max_open_leads', 50) }}" min="1" aria-label="Max open leads" placeholder="Max Open Leads" class="rounded border border-slate-300 px-3 py-1.5">
                <input type="time" name="work_start" value="{{ old('work_start', '09:00') }}" aria-label="Work hours start" class="rounded border border-slate-300 px-3 py-1.5">
                <input type="time" name="work_end" value="{{ old('work_end', '20:00') }}" aria-label="Work hours end" class="rounded border border-slate-300 px-3 py-1.5">
            </div>
            <div class="flex flex-wrap gap-4">
                <label class="flex items-center gap-1.5"><input type="checkbox" name="active" value="1" checked> Active</label>
                <label class="flex items-center gap-1.5"><input type="checkbox" name="accepts_new_leads" value="1" checked> Accepts New Leads</label>
            </div>
            <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-1.5 font-medium cursor-pointer">Save Routing Agent</button>
        </form>
    </div>

    @if(auth()->user()->hasRole('admin'))
    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-3">Create CRM Staff Account</h2>
        <form method="post" action="{{ route('crm.team.users.store') }}" class="space-y-3 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <input type="text" name="name" value="{{ old('name') }}" aria-label="Full name" placeholder="Full Name" required class="rounded border border-slate-300 px-3 py-1.5">
                <input type="email" name="email" value="{{ old('email') }}" aria-label="Work email" placeholder="Work Email" required class="rounded border border-slate-300 px-3 py-1.5">
                <select name="role" aria-label="Staff role" class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="agent" @selected(old('role') === 'agent')>Agent</option>
                    <option value="supervisor" @selected(old('role') === 'supervisor')>Supervisor</option>
                    <option value="analyst" @selected(old('role') === 'analyst')>Analyst (Read-only)</option>
                    <option value="admin" @selected(old('role') === 'admin')>Admin</option>
                </select>
                <input type="number" name="team_id" value="{{ old('team_id', 1) }}" min="1" aria-label="Team ID" placeholder="Team ID" class="rounded border border-slate-300 px-3 py-1.5">
            </div>
            <input type="password" name="password" aria-label="Password" placeholder="Strong Password (min 12 chars)" required minlength="12" class="w-full rounded border border-slate-300 px-3 py-1.5">
            <button type="submit" class="rounded bg-slate-800 text-white px-4 py-1.5 font-medium cursor-pointer">Create Staff User</button>
        </form>
    </div>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white rounded-lg border border-slate-200 overflow-x-auto">
        <div class="px-5 py-3 border-b font-semibold text-sm">Routing Roster & Live Workload</div>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left text-slate-600">
                <tr><th class="p-3">Agent</th><th class="p-3">Team / Group</th><th class="p-3">Open / Max</th><th class="p-3">Status</th><th class="p-3"></th></tr>
            </thead>
            <tbody>
                @forelse($profiles as $p)
                    <tr class="border-b last:border-0">
                        <td class="p-3 font-medium">{{ $p->user?->name ?: 'User #' . $p->user_id }}</td>
                        <td class="p-3">Team {{ $p->team_id }} · <code>{{ $p->routing_group }}</code></td>
                        <td class="p-3">{{ $p->open_lead_count }} / {{ $p->max_open_leads }}</td>
                        <td class="p-3">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $p->active ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-900' }}">{{ $p->active ? 'Active' : 'Inactive' }}</span>
                        </td>
                        <td class="p-3 text-right">
                            <form method="post" action="{{ route('crm.team.profiles.destroy', $p->id) }}" data-confirm="Remove {{ $p->user?->name ?: 'this user' }} from routing group {{ $p->routing_group }}?" data-confirm-label="Remove">
                                @csrf @method('DELETE')
                                <button type="submit" class="rounded border border-slate-300 px-2 py-1 text-xs hover:bg-slate-50 cursor-pointer">Remove</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-5 text-center text-slate-500">No routing agents configured yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
        <div class="px-5 py-3 border-b font-semibold text-sm">Round Robin Cursors</div>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left text-slate-600"><tr><th class="p-3">Group</th><th class="p-3">Last User</th></tr></thead>
            <tbody>
                @forelse($cursors as $c)
                    <tr class="border-b last:border-0"><td class="p-3 font-mono">{{ $c->routing_group }}</td><td class="p-3">#{{ $c->last_user_id }}</td></tr>
                @empty
                    <tr><td colspan="2" class="p-5 text-center text-slate-500">No Round Robin runs yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
