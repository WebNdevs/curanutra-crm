@extends('layouts.app', ['title' => 'Overview — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">CRM Overview</h1>

<div class="grid grid-cols-1 sm:grid-cols-2 {{ !empty($showOpsMetrics) ? 'lg:grid-cols-5' : 'lg:grid-cols-3' }} gap-4 mb-8">
    <div class="bg-white rounded-lg border border-slate-200 p-4">
        <div class="text-xs uppercase tracking-wider text-slate-500">Total Leads</div>
        <div class="text-3xl font-bold text-emerald-900 mt-1">{{ $totalLeads }}</div>
    </div>
    <div class="bg-white rounded-lg border border-slate-200 p-4">
        <div class="text-xs uppercase tracking-wider text-slate-500">Unassigned Active</div>
        <div class="text-3xl font-bold text-amber-700 mt-1">{{ $unassigned }}</div>
    </div>
    <div class="bg-white rounded-lg border border-slate-200 p-4">
        <div class="text-xs uppercase tracking-wider text-slate-500">Follow-ups Due</div>
        <div class="text-3xl font-bold text-slate-800 mt-1">{{ $followupsDue }}</div>
    </div>
    @if(!empty($showOpsMetrics))
        <div class="bg-white rounded-lg border border-slate-200 p-4">
            <div class="text-xs uppercase tracking-wider text-slate-500">Outbox Pending</div>
            <div class="text-3xl font-bold text-slate-800 mt-1">{{ $outboxPending }}</div>
        </div>
        <div class="bg-white rounded-lg border border-slate-200 p-4">
            <div class="text-xs uppercase tracking-wider text-slate-500">Failed Webhooks</div>
            <div class="text-3xl font-bold text-red-700 mt-1">{{ $webhookFailed }}</div>
        </div>
    @endif
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-3">Leads by Status</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-slate-500 border-b"><th class="py-2">Status</th><th class="py-2 text-right">Count</th></tr></thead>
            <tbody>
                @forelse($byStatus as $st => $cnt)
                    <tr class="border-b last:border-0"><td class="py-2 uppercase text-xs font-semibold">{{ $st }}</td><td class="py-2 text-right font-medium">{{ $cnt }}</td></tr>
                @empty
                    <tr><td colspan="2" class="py-4 text-slate-500">No leads yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-3">Leads by Channel</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-slate-500 border-b"><th class="py-2">Source</th><th class="py-2 text-right">Count</th></tr></thead>
            <tbody>
                @forelse($bySource as $src => $cnt)
                    <tr class="border-b last:border-0"><td class="py-2">{{ $src }}</td><td class="py-2 text-right font-medium">{{ $cnt }}</td></tr>
                @empty
                    <tr><td colspan="2" class="py-4 text-slate-500">No leads yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
