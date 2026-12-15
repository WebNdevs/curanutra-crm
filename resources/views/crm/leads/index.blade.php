@extends('layouts.app', ['title' => 'Lead Inbox — CuraNutra CRM'])

@section('content')
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-semibold text-slate-900">Lead Inbox</h1>
    @if(auth()->user()->isSupervisorOrAdmin())
        <a href="{{ route('crm.leads.export') }}" class="rounded border border-slate-300 bg-white px-3.5 py-1.5 text-sm font-medium hover:bg-slate-50">Export CSV</a>
    @endif
</div>

@if(!auth()->user()->hasRole('analyst'))
<div class="bg-white rounded-lg border border-slate-200 p-5 mb-6">
    <h2 class="text-sm font-semibold text-slate-700 mb-3">Quick Add Lead</h2>
    <form method="post" action="{{ route('crm.leads.store') }}" class="flex flex-wrap gap-2">
        @csrf
        <input type="text" name="name" placeholder="Customer Name" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <input type="text" name="phone" placeholder="Phone (+91...)" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <input type="email" name="email" placeholder="Email" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <select name="source_channel" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
            @foreach(\App\Services\LeadService::VALID_SOURCES as $src)
                <option value="{{ $src }}">{{ $src }}</option>
            @endforeach
        </select>
        <input type="text" name="initial_note" placeholder="Initial note" class="rounded border border-slate-300 px-3 py-1.5 text-sm flex-1 min-w-44">
        <button type="submit" class="rounded bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-1.5 text-sm font-medium cursor-pointer">Add Lead</button>
    </form>
</div>
@endif

<form method="get" action="{{ route('crm.leads.index') }}" class="flex flex-wrap gap-2 mb-4">
    <input type="search" name="s" value="{{ request('s') }}" placeholder="Search name, phone, email..." class="rounded border border-slate-300 px-3 py-1.5 text-sm w-64">
    <select name="status" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <option value="">All Statuses</option>
        @foreach(\App\Services\LeadService::VALID_STATUSES as $st)
            <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
        @endforeach
    </select>
    <select name="source" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <option value="">All Channels</option>
        @foreach(\App\Services\LeadService::VALID_SOURCES as $src)
            <option value="{{ $src }}" @selected(request('source') === $src)>{{ $src }}</option>
        @endforeach
    </select>
    <button type="submit" class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm hover:bg-slate-50 cursor-pointer">Filter</button>
</form>

<div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b text-slate-600 text-left">
            <tr>
                <th class="p-3">ID</th>
                <th class="p-3">Name</th>
                <th class="p-3">Phone (Masked)</th>
                <th class="p-3">Email (Masked)</th>
                <th class="p-3">Channel</th>
                <th class="p-3">Owner</th>
                <th class="p-3">Status</th>
                <th class="p-3">Created (IST)</th>
                <th class="p-3"></th>
            </tr>
        </thead>
        <tbody>
            @forelse($leads as $lead)
                <tr class="border-b last:border-0 hover:bg-slate-50">
                    <td class="p-3 text-slate-500">#{{ $lead->id }}</td>
                    <td class="p-3 font-medium">{{ $lead->contact?->display_name ?: 'Unnamed' }}</td>
                    <td class="p-3 font-mono text-xs">{{ \App\Services\LeadService::maskPhone($lead->contact?->normalized_phone) }}</td>
                    <td class="p-3 font-mono text-xs">{{ \App\Services\LeadService::maskEmail($lead->contact?->normalized_email) }}</td>
                    <td class="p-3">{{ $lead->source_channel }}</td>
                    <td class="p-3">{{ $lead->owner?->name ?: 'Unassigned' }}</td>
                    <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-100 uppercase">{{ $lead->status }}</span></td>
                    <td class="p-3 text-xs text-slate-500">{{ \App\Support\DisplayTime::format($lead->created_at, 'Y-m-d H:i', '') }}</td>
                    <td class="p-3 text-right">
                        <a href="{{ route('crm.leads.show', $lead->id) }}" class="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium hover:bg-slate-100">Open</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="p-6 text-center text-slate-500">No leads found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $leads->links() }}</div>
@endsection
