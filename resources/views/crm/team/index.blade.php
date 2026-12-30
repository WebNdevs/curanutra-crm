@extends('layouts.app', ['title' => 'Team & Routing — CuraNutra CRM'])

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Team & Round Robin Routing</h1>
        <p class="text-sm text-slate-600 mt-0.5">
            @if($isAdmin)
                Manage CRM staff accounts, teams, roles, account access, and Round Robin routing rules.
            @else
                Manage Round Robin routing profiles for Team {{ auth()->user()->team_id }}.
            @endif
        </p>
    </div>
</div>

@if($isAdmin && $teamSummary->isNotEmpty())
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-6">
    <a href="{{ route('crm.team.index') }}" class="rounded-lg border p-3.5 bg-white hover:border-emerald-500 transition {{ !request()->filled('team_id') ? 'border-emerald-600 ring-1 ring-emerald-500' : 'border-slate-200' }}">
        <div class="text-xs font-medium text-slate-500">All Teams</div>
        <div class="text-lg font-semibold text-slate-900 mt-0.5">{{ $teamSummary->sum('active_users') }} Active</div>
        <div class="text-xs text-slate-500">{{ $teamSummary->sum('total_users') }} total · {{ $teamSummary->sum('open_leads') }} open leads</div>
    </a>
    @foreach($teamSummary as $ts)
        <a href="{{ route('crm.team.index', array_merge(request()->except('page', 'edit_user'), ['team_id' => $ts->team_id])) }}" class="rounded-lg border p-3.5 bg-white hover:border-emerald-500 transition {{ (string) request('team_id') === (string) $ts->team_id ? 'border-emerald-600 ring-1 ring-emerald-500' : 'border-slate-200' }}">
            <div class="text-xs font-medium text-slate-500">Team {{ $ts->team_id }}</div>
            <div class="text-lg font-semibold text-slate-900 mt-0.5">{{ $ts->active_users }} Active</div>
            <div class="text-xs text-slate-500">{{ $ts->total_users }} total · {{ $ts->open_leads }} open leads</div>
        </a>
    @endforeach
</div>
@endif

@if($isAdmin && !empty($editingUser))
<div id="edit-user-card" class="bg-white rounded-lg border-2 border-emerald-600 p-5 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h2 class="text-base font-semibold text-emerald-950">Edit Staff Member: {{ $editingUser->name }}</h2>
        <a href="{{ route('crm.team.index') }}" class="rounded border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
    </div>
    <form method="post" action="{{ route('crm.team.users.update', $editingUser->id) }}" class="space-y-3 text-sm">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label for="edit_user_name" class="block text-xs text-slate-600 mb-1">Full Name</label>
                <input id="edit_user_name" type="text" name="name" value="{{ old('name', $editingUser->name) }}" required class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <div>
                <label for="edit_user_email" class="block text-xs text-slate-600 mb-1">Work Email</label>
                <input id="edit_user_email" type="email" name="email" value="{{ old('email', $editingUser->email) }}" required class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <div>
                <label for="edit_user_role" class="block text-xs text-slate-600 mb-1">Role</label>
                <select id="edit_user_role" name="role" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <option value="agent" @selected(old('role', $editingUser->role) === 'agent')>Agent</option>
                    <option value="supervisor" @selected(old('role', $editingUser->role) === 'supervisor')>Supervisor</option>
                    <option value="analyst" @selected(old('role', $editingUser->role) === 'analyst')>Analyst (Read-only)</option>
                    <option value="admin" @selected(old('role', $editingUser->role) === 'admin')>Super Admin</option>
                </select>
            </div>
            <div>
                <label for="edit_user_team" class="block text-xs text-slate-600 mb-1">Team ID</label>
                <input id="edit_user_team" type="number" name="team_id" value="{{ old('team_id', $editingUser->team_id) }}" min="1" max="9999" required class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
            <div>
                <label for="edit_user_password" class="block text-xs text-slate-600 mb-1">Reset Password (optional, min 12 chars)</label>
                <input id="edit_user_password" type="password" name="password" minlength="12" placeholder="Leave blank to keep current password" class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <label class="flex items-center gap-2 pb-1.5">
                <input type="checkbox" name="is_active" value="1" @checked(old('name') !== null ? old('is_active') : $editingUser->is_active)>
                <span>Account Active (can sign in and work leads)</span>
            </label>
        </div>
        <div class="flex flex-wrap items-center gap-2 pt-1">
            <button type="submit" class="rounded bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-1.5 font-medium cursor-pointer">Save Staff Changes</button>
            <a href="{{ route('crm.team.index') }}" class="rounded border border-slate-300 px-4 py-1.5 text-slate-700 hover:bg-slate-50">Cancel</a>
        </div>
    </form>
</div>
@endif

@if($isAdmin && $staffUsers)
<div class="bg-white rounded-lg border border-slate-200 mb-6 overflow-hidden">
    <div class="px-5 py-4 border-b flex flex-wrap items-center justify-between gap-3">
        <div class="font-semibold text-sm text-slate-900">CRM Staff Directory ({{ $staffUsers->total() }})</div>
        <form method="get" action="{{ route('crm.team.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" name="q" value="{{ request('q') }}" aria-label="Search staff" placeholder="Search name or email..." class="rounded border border-slate-300 px-2.5 py-1.5 min-w-40">
            <input type="number" name="team_id" value="{{ request('team_id') }}" min="1" aria-label="Filter team ID" placeholder="Team ID" class="rounded border border-slate-300 px-2.5 py-1.5 w-24">
            <select name="role" aria-label="Filter role" class="rounded border border-slate-300 px-2.5 py-1.5 bg-white">
                <option value="">All Roles</option>
                <option value="admin" @selected(request('role') === 'admin')>Super Admin</option>
                <option value="supervisor" @selected(request('role') === 'supervisor')>Supervisor</option>
                <option value="agent" @selected(request('role') === 'agent')>Agent</option>
                <option value="analyst" @selected(request('role') === 'analyst')>Analyst</option>
            </select>
            <select name="status" aria-label="Filter status" class="rounded border border-slate-300 px-2.5 py-1.5 bg-white">
                <option value="">All Status</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            </select>
            <button type="submit" class="rounded bg-slate-800 hover:bg-slate-900 text-white px-3 py-1.5 font-medium cursor-pointer">Filter</button>
            @if(request()->hasAny(['q', 'team_id', 'role', 'status']))
                <a href="{{ route('crm.team.index') }}" class="rounded border border-slate-300 px-2.5 py-1.5 text-slate-700 hover:bg-slate-50">Reset</a>
            @endif
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm responsive-stack-table">
            <thead class="bg-slate-50 border-b text-left text-slate-600">
                <tr>
                    <th class="p-3">Staff Member</th>
                    <th class="p-3">Role</th>
                    <th class="p-3">Team</th>
                    <th class="p-3">Activity (IST)</th>
                    <th class="p-3">Workload & Routing</th>
                    <th class="p-3">Status</th>
                    <th class="p-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($staffUsers as $member)
                    @php
                        $memberOpen = (int) ($staffOpenCounts[$member->id] ?? 0);
                        $memberProfiles = $staffProfilesByUser->get($member->id, collect());
                        $isSelf = (int) $member->id === (int) auth()->id();
                        $lastLoginAt = $staffLastLogins->get($member->id);
                        $lastActiveAt = $staffLastActives->get($member->id);
                        $isOnlineNow = $member->is_active && $lastActiveAt && $lastActiveAt->gte(now()->subMinutes(5));
                    @endphp
                    <tr class="border-b last:border-0 {{ !$member->is_active ? 'bg-slate-50/70 text-slate-500' : '' }}">
                        <td class="p-3" data-label="Staff Member">
                            <div class="font-medium text-slate-900">
                                {{ $member->name }}
                                @if($isSelf)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-900 text-[11px] font-semibold">You</span>
                                @endif
                            </div>
                            <div class="text-xs text-slate-500">{{ $member->email }}</div>
                        </td>
                        <td class="p-3" data-label="Role">
                            <span class="inline-block px-2 py-0.5 rounded text-xs font-semibold {{ $member->role === 'admin' ? 'bg-purple-100 text-purple-900' : ($member->role === 'supervisor' ? 'bg-blue-100 text-blue-900' : ($member->role === 'analyst' ? 'bg-slate-200 text-slate-800' : 'bg-emerald-100 text-emerald-900')) }}">
                                {{ $member->role === 'admin' ? 'Super Admin' : ucfirst($member->role) }}
                            </span>
                        </td>
                        <td class="p-3 whitespace-nowrap" data-label="Team">Team {{ $member->team_id }}</td>
                        <td class="p-3 text-xs whitespace-nowrap" data-label="Activity (IST)">
                            <div class="flex items-center gap-1.5">
                                @if($isOnlineNow)
                                    <span class="inline-block h-2 w-2 rounded-full bg-emerald-500" title="Active in last 5 minutes"></span>
                                    <span class="font-medium text-emerald-800">Online · {{ \App\Support\DisplayTime::format($lastActiveAt) }}</span>
                                @else
                                    <span class="text-slate-700">Active: {{ \App\Support\DisplayTime::format($lastActiveAt) ?: 'Never' }}</span>
                                @endif
                            </div>
                            <div class="text-slate-500 mt-0.5">Login: {{ \App\Support\DisplayTime::format($lastLoginAt) ?: 'Never' }}</div>
                        </td>
                        <td class="p-3 text-xs" data-label="Workload & Routing">
                            <div>{{ $memberOpen }} open leads</div>
                            @if($memberProfiles->isNotEmpty())
                                <div class="text-slate-500 mt-0.5">
                                    Routing: {{ $memberProfiles->pluck('routing_group')->implode(', ') }}
                                </div>
                            @endif
                        </td>
                        <td class="p-3" data-label="Status">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $member->is_active ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-900' }}">
                                {{ $member->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="p-3 text-right" data-label="Actions">
                            <div class="inline-flex flex-wrap justify-end items-center gap-1.5">
                                <a href="{{ route('crm.team.index', ['edit_user' => $member->id]) }}#edit-user-card" class="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</a>
                                @if(!$isSelf)
                                    <form method="post" action="{{ route('crm.team.users.toggle', $member->id) }}" data-confirm="{{ $member->is_active ? 'Deactivate' : 'Activate' }} {{ $member->name }}? {{ $member->is_active ? 'They will immediately lose CRM access and stop receiving Round Robin leads.' : 'They will be able to sign in again.' }}" data-confirm-label="{{ $member->is_active ? 'Deactivate' : 'Activate' }}">
                                        @csrf
                                        <button type="submit" class="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium {{ $member->is_active ? 'text-amber-800 hover:bg-amber-50' : 'text-emerald-800 hover:bg-emerald-50' }} cursor-pointer">
                                            {{ $member->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                    <form method="post" action="{{ route('crm.team.users.destroy', $member->id) }}" data-confirm="Permanently delete {{ $member->name }} ({{ $member->email }})? Any currently assigned leads or conversations will become unassigned. For audit history, Deactivate is usually safer." data-confirm-label="Delete User">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded border border-red-200 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-50 cursor-pointer">Delete</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-5 text-center text-slate-500">No staff accounts matched your filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($staffUsers->hasPages())
        <div class="px-5 py-3 border-t">{{ $staffUsers->links() }}</div>
    @endif
</div>
@endif

<div class="grid grid-cols-1 {{ $isAdmin ? 'lg:grid-cols-2' : '' }} gap-6 mb-6">
    @php
        $epHours = ['start' => '09:00', 'end' => '20:00'];
        if (!empty($editingProfile?->working_hours_json)) {
            $decodedHours = json_decode((string) $editingProfile->working_hours_json, true);
            if (is_array($decodedHours)) {
                $epHours['start'] = $decodedHours['start'] ?? '09:00';
                $epHours['end'] = $decodedHours['end'] ?? '20:00';
            }
        }
        $useCreateUserOld = empty($editingUser);
        $useEditProfileOld = !empty($editingProfile);
    @endphp
    <div id="routing-profile-card" class="bg-white rounded-xl border {{ $editingProfile ? 'border-2 border-emerald-600' : 'border-emerald-200' }} overflow-hidden min-w-0">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#F7FCEE] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-emerald-950">
                    {{ $editingProfile ? 'Edit Agent Routing Profile: ' . ($editingProfile->user?->name ?: 'User #' . $editingProfile->user_id) : 'Configure Agent Routing Profile' }}
                </h2>
                <p class="text-xs text-slate-500">Assign Round Robin eligibility, caps, and IST shift hours</p>
            </div>
            @if($editingProfile)
                <a href="{{ route('crm.team.index') }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-700 hover:bg-slate-50">Cancel</a>
            @endif
        </div>
        <form method="post" action="{{ route('crm.team.profiles.store') }}" class="p-5 space-y-3.5 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="routing_user_id" class="block text-xs font-medium text-emerald-950 mb-1">Staff Member</label>
                    <select id="routing_user_id" name="user_id" aria-label="Staff user" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                        <option value="">Select Active Staff User...</option>
                        @if($editingProfile && $editingProfile->user && !$users->contains('id', $editingProfile->user_id))
                            <option value="{{ $editingProfile->user_id }}" selected>{{ $editingProfile->user->name }} ({{ $editingProfile->user->role }} · Inactive)</option>
                        @endif
                        @foreach($users as $u)
                            <option value="{{ $u->id }}" @selected(($useEditProfileOld ? $editingProfile->user_id : old('user_id')) == $u->id)>{{ $u->name }} ({{ $u->role === 'admin' ? 'Super Admin' : $u->role }} · T{{ $u->team_id }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="routing_group_input" class="block text-xs font-medium text-emerald-950 mb-1">Routing Group</label>
                    <input id="routing_group_input" type="text" name="routing_group" value="{{ $useEditProfileOld ? $editingProfile->routing_group : old('routing_group', 'default') }}" aria-label="Routing group" placeholder="default" class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label for="routing_team_id" class="block text-xs font-medium text-emerald-950 mb-1">Team ID</label>
                    @if($isAdmin)
                        <input id="routing_team_id" type="number" name="team_id" value="{{ $useEditProfileOld ? $editingProfile->team_id : old('team_id', 1) }}" min="1" max="9999" aria-label="Team ID" placeholder="1" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    @else
                        <input id="routing_team_id" type="number" name="team_id" value="{{ auth()->user()->team_id }}" readonly aria-label="Team ID" class="w-full rounded border border-slate-300 bg-slate-50 text-slate-600 px-3 py-1.5">
                    @endif
                </div>
                <div>
                    <label for="routing_max_leads" class="block text-xs font-medium text-emerald-950 mb-1">Max Open Leads</label>
                    <input id="routing_max_leads" type="number" name="max_open_leads" value="{{ $useEditProfileOld ? $editingProfile->max_open_leads : old('max_open_leads', 50) }}" min="1" aria-label="Max open leads" placeholder="50" class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label for="routing_work_start" class="block text-xs font-medium text-emerald-950 mb-1">Shift Start (IST)</label>
                    <input id="routing_work_start" type="time" name="work_start" value="{{ $useEditProfileOld ? $epHours['start'] : old('work_start', '09:00') }}" aria-label="Work hours start" class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label for="routing_work_end" class="block text-xs font-medium text-emerald-950 mb-1">Shift End (IST)</label>
                    <input id="routing_work_end" type="time" name="work_end" value="{{ $useEditProfileOld ? $epHours['end'] : old('work_end', '20:00') }}" aria-label="Work hours end" class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
            </div>
            <div class="flex flex-wrap gap-4 pt-1">
                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="active" value="1" @checked($useEditProfileOld ? $editingProfile->active : true)> Active</label>
                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="accepts_new_leads" value="1" @checked($useEditProfileOld ? $editingProfile->accepts_new_leads : true)> Accepts New Leads</label>
            </div>
            <button type="submit" class="rounded-lg bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-2 font-medium cursor-pointer">
                {{ $editingProfile ? 'Update Routing Agent' : 'Save Routing Agent' }}
            </button>
        </form>
    </div>

    @if($isAdmin)
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden min-w-0">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#F7FCEE]">
            <h2 class="text-base font-semibold text-emerald-950">Create CRM Staff Account</h2>
            <p class="text-xs text-slate-500">Onboard agents, supervisors, analysts, or super admins</p>
        </div>
        <form method="post" action="{{ route('crm.team.users.store') }}" class="p-5 space-y-3.5 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="create_user_name" class="block text-xs font-medium text-emerald-950 mb-1">Full Name</label>
                    <input id="create_user_name" type="text" name="name" value="{{ $useCreateUserOld ? old('name') : '' }}" aria-label="Full name" placeholder="e.g. Priya Sharma" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label for="create_user_email" class="block text-xs font-medium text-emerald-950 mb-1">Work Email</label>
                    <input id="create_user_email" type="email" name="email" value="{{ $useCreateUserOld ? old('email') : '' }}" aria-label="Work email" placeholder="priya@curanutra.in" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label for="create_user_role" class="block text-xs font-medium text-emerald-950 mb-1">Role</label>
                    <select id="create_user_role" name="role" aria-label="Staff role" class="w-full rounded border border-slate-300 px-3 py-1.5">
                        <option value="agent" @selected($useCreateUserOld && old('role') === 'agent')>Agent</option>
                        <option value="supervisor" @selected($useCreateUserOld && old('role') === 'supervisor')>Supervisor</option>
                        <option value="analyst" @selected($useCreateUserOld && old('role') === 'analyst')>Analyst (Read-only)</option>
                        <option value="admin" @selected($useCreateUserOld && old('role') === 'admin')>Super Admin</option>
                    </select>
                </div>
                <div>
                    <label for="create_user_team" class="block text-xs font-medium text-emerald-950 mb-1">Team ID</label>
                    <input id="create_user_team" type="number" name="team_id" value="{{ $useCreateUserOld ? old('team_id', 1) : 1 }}" min="1" max="9999" aria-label="Team ID" placeholder="1" class="w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
            </div>
            <div>
                <label for="create_user_password" class="block text-xs font-medium text-emerald-950 mb-1">Password (min 12 characters)</label>
                <input id="create_user_password" type="password" name="password" aria-label="Password" placeholder="Enter strong password" required minlength="12" class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <button type="submit" class="rounded-lg bg-emerald-950 hover:bg-emerald-900 text-white px-4 py-2 font-medium cursor-pointer">Create Staff User</button>
        </form>
    </div>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-emerald-100 bg-[#F7FCEE] font-semibold text-sm text-emerald-950">Routing Roster & Live Workload</div>
        <table class="w-full text-sm responsive-stack-table">
            <thead class="border-b text-left">
                <tr><th class="p-3">Agent</th><th class="p-3">Team / Group</th><th class="p-3">Hours (IST)</th><th class="p-3">Open / Max</th><th class="p-3">Status</th><th class="p-3 text-right">Actions</th></tr>
            </thead>
            <tbody>
                @forelse($profiles as $p)
                    @php
                        $pHours = $p->working_hours_json ? json_decode((string) $p->working_hours_json, true) : null;
                    @endphp
                    <tr class="border-b last:border-0">
                        <td class="p-3 font-medium" data-label="Agent">
                            {{ $p->user?->name ?: 'User #' . $p->user_id }}
                            @if($p->user && !$p->user->is_active)
                                <span class="ml-1 text-xs text-red-700">(User Inactive)</span>
                            @endif
                        </td>
                        <td class="p-3 whitespace-nowrap" data-label="Team / Group">Team {{ $p->team_id }} · <code>{{ $p->routing_group }}</code></td>
                        <td class="p-3 whitespace-nowrap text-xs text-slate-600" data-label="Hours (IST)">{{ is_array($pHours) && !empty($pHours['start']) && !empty($pHours['end']) ? $pHours['start'] . '–' . $pHours['end'] : '24x7' }}</td>
                        <td class="p-3 whitespace-nowrap" data-label="Open / Max">{{ $p->open_lead_count }} / {{ $p->max_open_leads }}</td>
                        <td class="p-3" data-label="Status">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $p->active ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-900' }}">{{ $p->active ? 'Active' : 'Inactive' }}</span>
                        </td>
                        <td class="p-3 text-right" data-label="Actions">
                            <div class="inline-flex flex-wrap items-center gap-1.5">
                                <a href="{{ route('crm.team.index', ['edit_profile' => $p->id]) }}#routing-profile-card" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs hover:bg-slate-50">Edit</a>
                                <form method="post" action="{{ route('crm.team.profiles.destroy', $p->id) }}" data-confirm="Remove {{ $p->user?->name ?: 'this user' }} from routing group {{ $p->routing_group }}?" data-confirm-label="Remove">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs hover:bg-slate-50 cursor-pointer">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center text-slate-500">No routing agents configured yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-emerald-100 bg-[#F7FCEE] font-semibold text-sm text-emerald-950">Round Robin Cursors</div>
        <table class="w-full text-sm">
            <thead class="border-b text-left"><tr><th class="p-3">Group</th><th class="p-3">Last User</th></tr></thead>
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
