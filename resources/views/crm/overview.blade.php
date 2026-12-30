@extends('layouts.app', ['title' => 'Overview — CuraNutra CRM'])

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-semibold text-emerald-950">CRM Overview</h1>
        <p class="text-sm text-slate-600 mt-0.5">Real-time lead pipeline, customer conversations, and automation health.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <a href="{{ route('crm.leads.index') }}" class="rounded-lg bg-white border border-emerald-200 px-3.5 py-2 font-medium text-emerald-950 hover:bg-emerald-100/60 transition-colors shadow-xs">Open Lead Inbox</a>
        <a href="{{ route('crm.conversations.index') }}" class="rounded-lg bg-emerald-800 hover:bg-emerald-900 text-white px-3.5 py-2 font-medium transition-colors">Open Conversations</a>
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 {{ !empty($showOpsMetrics) ? 'lg:grid-cols-5' : 'lg:grid-cols-3' }} gap-4 mb-6">
    <div class="bg-white rounded-xl border border-emerald-200 border-t-4 border-t-emerald-800 p-4">
        <div class="flex items-center justify-between">
            <div class="text-xs font-medium uppercase tracking-wider text-slate-500">Total Leads</div>
            <span class="h-8 w-8 rounded-lg bg-emerald-100 text-emerald-800 inline-flex items-center justify-center">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </span>
        </div>
        <div class="text-3xl font-bold text-emerald-950 mt-2">{{ $totalLeads }}</div>
        <div class="text-[11px] text-emerald-700 font-medium mt-1">{{ $conversionRate }}% conversion rate</div>
    </div>

    <div class="bg-white rounded-xl border border-emerald-200 border-t-4 border-t-amber-500 p-4">
        <div class="flex items-center justify-between">
            <div class="text-xs font-medium uppercase tracking-wider text-slate-500">Unassigned Active</div>
            <span class="h-8 w-8 rounded-lg bg-amber-100 text-amber-800 inline-flex items-center justify-center">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </span>
        </div>
        <div class="text-3xl font-bold text-amber-700 mt-2">{{ $unassigned }}</div>
        <div class="text-[11px] text-slate-500 mt-1">Awaiting agent ownership</div>
    </div>

    <div class="bg-white rounded-xl border border-emerald-200 border-t-4 border-t-emerald-500 p-4">
        <div class="flex items-center justify-between">
            <div class="text-xs font-medium uppercase tracking-wider text-slate-500">Follow-ups Due</div>
            <span class="h-8 w-8 rounded-lg bg-emerald-100 text-emerald-800 inline-flex items-center justify-center">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
            </span>
        </div>
        <div class="text-3xl font-bold text-emerald-900 mt-2">{{ $followupsDue }}</div>
        <div class="text-[11px] text-slate-500 mt-1">Scheduled queue ready</div>
    </div>

    @if(!empty($showOpsMetrics))
        <div class="bg-white rounded-xl border border-emerald-200 border-t-4 border-t-emerald-400 p-4">
            <div class="flex items-center justify-between">
                <div class="text-xs font-medium uppercase tracking-wider text-slate-500">Outbox Pending</div>
                <span class="h-8 w-8 rounded-lg bg-emerald-100 text-emerald-800 inline-flex items-center justify-center">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                </span>
            </div>
            <div class="text-3xl font-bold text-slate-800 mt-2">{{ $outboxPending }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Pending / retry dispatch</div>
        </div>

        <div class="bg-white rounded-xl border border-emerald-200 border-t-4 border-t-red-500 p-4">
            <div class="flex items-center justify-between">
                <div class="text-xs font-medium uppercase tracking-wider text-slate-500">Failed Webhooks</div>
                <span class="h-8 w-8 rounded-lg bg-red-100 text-red-700 inline-flex items-center justify-center">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </span>
            </div>
            <div class="text-3xl font-bold text-red-700 mt-2">{{ $webhookFailed }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Retry / dead-letter events</div>
        </div>
    @endif
</div>

@php
    $trendMax = max(1, (int) collect($dailyTrend)->max('count'));
    $trendTotal = (int) collect($dailyTrend)->sum('count');
    $chartW = 620;
    $chartH = 190;
    $padL = 38;
    $padR = 24;
    $padT = 24;
    $padB = 34;
    $plotW = $chartW - $padL - $padR;
    $plotH = $chartH - $padT - $padB;
    $nDays = max(1, count($dailyTrend) - 1);
    $points = [];
    foreach ($dailyTrend as $idx => $day) {
        $px = $padL + ($plotW * ($idx / $nDays));
        $py = $padT + $plotH - (($day['count'] / $trendMax) * $plotH);
        $points[] = [
            'x' => round($px, 1),
            'y' => round($py, 1),
            'label' => $day['label'],
            'count' => (int) $day['count'],
        ];
    }
    $polylinePoints = collect($points)->map(fn ($pt) => $pt['x'] . ',' . $pt['y'])->implode(' ');
    $areaPath = '';
    if (count($points) > 0) {
        $first = $points[0];
        $last = $points[count($points) - 1];
        $baseY = $padT + $plotH;
        $areaPath = "M {$first['x']},{$baseY} "
            . collect($points)->map(fn ($pt) => "L {$pt['x']},{$pt['y']}")->implode(' ')
            . " L {$last['x']},{$baseY} Z";
    }

    $palette = ['#1B3B1A', '#2E5D2C', '#5B8F43', '#8FCF6A', '#D97706', '#2563EB'];
    $sourceTotal = max(1, (int) array_sum($bySource));
    $donutCirc = 2 * M_PI * 52;
    $offsetAcc = 0.0;
    $donutSegments = [];
    $colorIdx = 0;
    foreach ($bySource as $src => $cnt) {
        $frac = ((int) $cnt) / $sourceTotal;
        $segLen = $frac * $donutCirc;
        $donutSegments[] = [
            'label' => ucwords(str_replace('_', ' ', (string) $src)),
            'count' => (int) $cnt,
            'pct' => round($frac * 100, 1),
            'color' => $palette[$colorIdx % count($palette)],
            'dash' => round($segLen, 2) . ' ' . round($donutCirc, 2),
            'offset' => round(-$offsetAcc, 2),
        ];
        $offsetAcc += $segLen;
        $colorIdx++;
    }

    $statusOrder = ['new', 'contacted', 'qualified', 'converted', 'lost', 'archived'];
    $statusBars = [];
    foreach ($statusOrder as $st) {
        if (isset($byStatus[$st]) || in_array($st, ['new', 'contacted', 'qualified', 'converted'], true)) {
            $statusBars[$st] = (int) ($byStatus[$st] ?? 0);
        }
    }
    foreach ($byStatus as $st => $cnt) {
        if (!isset($statusBars[$st])) {
            $statusBars[$st] = (int) $cnt;
        }
    }
    $statusMax = max(1, (int) (collect($statusBars)->max() ?? 1));
@endphp

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="lg:col-span-2 bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#F7FCEE] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-emerald-950">7-Day Lead Intake Trend</h2>
                <p class="text-xs text-slate-600">Daily new leads captured across all connected channels (IST)</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-950 text-xs font-semibold">{{ $trendTotal }} leads (7d)</span>
        </div>
        <div class="p-4 sm:p-5">
            <svg viewBox="0 0 {{ $chartW }} {{ $chartH }}" class="w-full h-52 overflow-visible" role="img" aria-label="7-Day Lead Intake Trend Chart">
                <defs>
                    <linearGradient id="pistachioAreaGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#8FCF6A" stop-opacity="0.48" />
                        <stop offset="100%" stop-color="#F3FBE6" stop-opacity="0.02" />
                    </linearGradient>
                </defs>

                @for($g = 0; $g <= 4; $g++)
                    @php
                        $gy = round($padT + ($plotH * ($g / 4)), 1);
                        $gVal = (int) round($trendMax * (1 - ($g / 4)));
                    @endphp
                    <line x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $chartW - $padR }}" y2="{{ $gy }}" stroke="#E2F4C8" stroke-width="1" stroke-dasharray="{{ $g === 4 ? '0' : '4 4' }}" />
                    <text x="{{ $padL - 8 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="10" fill="#64748B">{{ $gVal }}</text>
                @endfor

                @foreach($points as $pt)
                    @php
                        $barBaseY = $padT + $plotH;
                        $barH = max(0, $barBaseY - $pt['y']);
                    @endphp
                    @if($barH > 0)
                        <rect x="{{ $pt['x'] - 10 }}" y="{{ $pt['y'] }}" width="20" height="{{ $barH }}" rx="4" fill="#C7E9A5" fill-opacity="0.42" />
                    @endif
                @endforeach

                @if($areaPath !== '')
                    <path d="{{ $areaPath }}" fill="url(#pistachioAreaGrad)" />
                    <polyline fill="none" stroke="#2E5D2C" stroke-width="2.75" stroke-linecap="round" stroke-linejoin="round" points="{{ $polylinePoints }}" />
                @endif

                @foreach($points as $pt)
                    <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#2E5D2C" stroke-width="2.5">
                        <title>{{ $pt['label'] }}: {{ $pt['count'] }} lead(s)</title>
                    </circle>
                    <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" text-anchor="middle" font-size="10" font-weight="600" fill="#1B3B1A">{{ $pt['count'] }}</text>
                    <text x="{{ $pt['x'] }}" y="{{ $chartH - 8 }}" text-anchor="middle" font-size="10" fill="#475569">{{ $pt['label'] }}</text>
                @endforeach
            </svg>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden flex flex-col">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#F7FCEE]">
            <h2 class="text-base font-semibold text-emerald-950">Channel Mix</h2>
            <p class="text-xs text-slate-600">Leads distribution by source</p>
        </div>
        <div class="p-5 flex-1 flex flex-col justify-center">
            @if(count($donutSegments) > 0)
                <div class="flex flex-col sm:flex-row lg:flex-col xl:flex-row items-center gap-5">
                    <div class="relative w-36 h-36 shrink-0">
                        <svg viewBox="0 0 160 160" class="w-full h-full -rotate-90" role="img" aria-label="Channel Mix Donut Chart">
                            <circle cx="80" cy="80" r="52" fill="none" stroke="#F3FBE6" stroke-width="20" />
                            @foreach($donutSegments as $seg)
                                <circle cx="80" cy="80" r="52" fill="none" stroke="{{ $seg['color'] }}" stroke-width="20" stroke-dasharray="{{ $seg['dash'] }}" stroke-dashoffset="{{ $seg['offset'] }}">
                                    <title>{{ $seg['label'] }}: {{ $seg['count'] }} ({{ $seg['pct'] }}%)</title>
                                </circle>
                            @endforeach
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none">
                            <span class="text-xl font-bold text-emerald-950 leading-none">{{ $totalLeads }}</span>
                            <span class="text-[10px] uppercase tracking-wider text-slate-500 mt-1">Total</span>
                        </div>
                    </div>
                    <div class="flex-1 w-full space-y-2 text-xs">
                        @foreach($donutSegments as $seg)
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="h-2.5 w-2.5 rounded-full shrink-0" style="background-color: {{ $seg['color'] }}"></span>
                                    <span class="font-medium text-slate-700 truncate">{{ $seg['label'] }}</span>
                                </div>
                                <span class="font-semibold text-emerald-950 whitespace-nowrap">{{ $seg['count'] }} <span class="text-slate-400 font-normal">({{ $seg['pct'] }}%)</span></span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="py-8 text-center text-sm text-slate-500">No leads captured yet.</div>
            @endif
        </div>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#F7FCEE] flex items-center justify-between">
            <h2 class="text-base font-semibold text-emerald-950">Leads by Status</h2>
            <span class="text-xs font-medium text-emerald-800">{{ $conversionRate }}% Converted</span>
        </div>
        <div class="p-5">
            @if(!empty($byStatus))
                <div class="grid grid-cols-4 sm:grid-cols-6 gap-2.5 items-end h-40 pt-4 pb-2 border-b border-emerald-100">
                    @foreach($statusBars as $st => $cnt)
                        @php $barPct = $cnt > 0 ? max(12, (int) round(($cnt / $statusMax) * 100)) : 4; @endphp
                        <div class="flex flex-col items-center justify-end h-full gap-1.5">
                            <span class="text-xs font-bold text-emerald-950">{{ $cnt }}</span>
                            <div class="w-full max-w-9 bg-emerald-50 border border-emerald-100 rounded-t-lg h-24 flex items-end overflow-hidden">
                                <div class="w-full rounded-t-md {{ $cnt > 0 ? 'bg-gradient-to-t from-emerald-900 via-emerald-700 to-emerald-400' : 'bg-slate-200' }}" style="height: {{ $barPct }}%"></div>
                            </div>
                            <span class="text-[10px] uppercase font-semibold text-slate-600 truncate max-w-full" title="{{ $st }}">{{ $st }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="py-6 text-sm text-slate-500">No leads yet.</div>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#F7FCEE]">
            <h2 class="text-base font-semibold text-emerald-950">Leads by Channel</h2>
        </div>
        @php $sourceBarMax = max(1, (int) (collect($bySource)->max() ?? 1)); @endphp
        <div class="p-5 space-y-3">
            @forelse($bySource as $src => $cnt)
                @php $pct = min(100, max(6, (int) round(((int) $cnt / $sourceBarMax) * 100))); @endphp
                <div>
                    <div class="flex items-center justify-between text-xs mb-1">
                        <span class="capitalize font-semibold text-slate-700">{{ str_replace('_', ' ', $src) }}</span>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-950 font-semibold">{{ $cnt }}</span>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-emerald-50 overflow-hidden border border-emerald-100">
                        <div class="h-full rounded-full bg-gradient-to-r from-emerald-800 to-emerald-400" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
            @empty
                <div class="py-6 text-sm text-slate-500">No leads yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
