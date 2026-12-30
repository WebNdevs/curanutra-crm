@extends('layouts.app', ['title' => 'Lead Inbox — CuraNutra CRM'])

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <h1 class="text-2xl font-semibold text-slate-900">Lead Inbox</h1>
    @if(auth()->user()->isSupervisorOrAdmin())
        <a href="{{ route('crm.leads.export', request()->only(['status', 'source', 's'])) }}" class="rounded border border-slate-300 bg-white px-3.5 py-1.5 text-sm font-medium hover:bg-slate-50">Export CSV</a>
    @endif
</div>

@if(!auth()->user()->hasRole('analyst'))
<div class="bg-white rounded-xl border border-emerald-200 overflow-hidden mb-6">
    <div class="px-5 py-3 border-b border-emerald-100 bg-[#F7FCEE] flex items-center justify-between">
        <h2 class="text-sm font-semibold text-emerald-950">Quick Add Lead</h2>
        <span class="text-xs text-slate-500">Creates contact + auto-routes by team rules</span>
    </div>
    <form method="post" action="{{ route('crm.leads.store') }}" class="p-5 flex flex-wrap gap-2.5 items-center">
        @csrf
        <input type="text" name="name" value="{{ old('name') }}" aria-label="Customer Name" placeholder="Customer Name" class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-auto">
        <input type="text" name="phone" value="{{ old('phone') }}" aria-label="Phone number" placeholder="Phone (+91...)" class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-auto">
        <input type="email" name="email" value="{{ old('email') }}" aria-label="Email address" placeholder="Email" class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-auto">
        <select name="source_channel" aria-label="Lead channel" class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-auto">
            @foreach(\App\Services\LeadService::VALID_SOURCES as $src)
                <option value="{{ $src }}" @selected(old('source_channel', 'manual') === $src)>{{ ucwords(str_replace('_', ' ', $src)) }}</option>
            @endforeach
        </select>
        <input type="text" name="initial_note" value="{{ old('initial_note') }}" aria-label="Initial note" placeholder="Initial note" class="rounded border border-slate-300 px-3 py-1.5 text-sm flex-1 min-w-44">
        <button type="submit" class="rounded-lg bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-2 text-sm font-medium cursor-pointer w-full sm:w-auto">Add Lead</button>
    </form>
</div>
@endif

<form method="get" action="{{ route('crm.leads.index') }}" class="flex flex-wrap gap-2 mb-4">
    <input type="search" name="s" value="{{ request('s') }}" aria-label="Search leads" placeholder="Search name, phone, email..." class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-64">
    <select name="status" aria-label="Filter by status" class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-auto">
        <option value="">All Statuses</option>
        @foreach(\App\Services\LeadService::VALID_STATUSES as $st)
            <option value="{{ $st }}" @selected(request('status') === $st)>{{ ucwords(str_replace('_', ' ', $st)) }}</option>
        @endforeach
    </select>
    <select name="source" aria-label="Filter by channel" class="rounded border border-slate-300 px-3 py-1.5 text-sm w-full sm:w-auto">
        <option value="">All Channels</option>
        @foreach(\App\Services\LeadService::VALID_SOURCES as $src)
            <option value="{{ $src }}" @selected(request('source') === $src)>{{ ucwords(str_replace('_', ' ', $src)) }}</option>
        @endforeach
    </select>
    <button type="submit" class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm hover:bg-slate-50 cursor-pointer">Filter</button>
</form>

<div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
    <table class="w-full text-sm responsive-stack-table">
        <thead class="border-b text-left">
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
                @php
                    $statusClasses = match($lead->status) {
                        'converted' => 'bg-emerald-800 text-white',
                        'qualified' => 'bg-emerald-100 text-emerald-950',
                        'contacted' => 'bg-blue-100 text-blue-900',
                        'lost', 'archived' => 'bg-red-100 text-red-900',
                        default => 'bg-emerald-50 text-emerald-900 border border-emerald-200',
                    };
                @endphp
                <tr class="border-b last:border-0">
                    <td class="p-3 text-slate-500 font-mono text-xs" data-label="Lead ID">#{{ $lead->id }}</td>
                    <td class="p-3 font-medium text-slate-900" data-label="Name">{{ $lead->contact?->display_name ?: 'Unnamed' }}</td>
                    <td class="p-3 font-mono text-xs text-slate-700" data-label="Phone">{{ \App\Services\LeadService::maskPhone($lead->contact?->normalized_phone) }}</td>
                    <td class="p-3 font-mono text-xs text-slate-700" data-label="Email">{{ \App\Services\LeadService::maskEmail($lead->contact?->normalized_email) }}</td>
                    <td class="p-3" data-label="Channel"><span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-xs font-medium">{{ $lead->source_channel }}</span></td>
                    <td class="p-3" data-label="Owner">{{ $lead->owner?->name ?: 'Unassigned' }}</td>
                    <td class="p-3" data-label="Status"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase {{ $statusClasses }}">{{ $lead->status }}</span></td>
                    <td class="p-3 text-xs text-slate-500 whitespace-nowrap" data-label="Created (IST)">{{ \App\Support\DisplayTime::format($lead->created_at, 'Y-m-d H:i', '') }}</td>
                    <td class="p-3 text-right">
                        <a href="{{ route('crm.leads.show', $lead->id) }}" class="inline-block rounded-lg border border-emerald-200 bg-white px-3 py-1 text-xs font-medium text-emerald-950 hover:bg-emerald-50">Open</a>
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
