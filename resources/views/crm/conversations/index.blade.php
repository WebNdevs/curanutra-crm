@extends('layouts.app', ['title' => 'Conversation Inbox — CuraNutra CRM'])

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h1 class="text-2xl font-semibold text-emerald-950">Conversation Inbox</h1>
    <form method="get" action="{{ route('crm.conversations.index') }}" class="flex flex-wrap gap-2">
        <select name="channel" aria-label="Filter by channel" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
            <option value="">All Channels</option>
            <option value="whatsapp" @selected(request('channel') === 'whatsapp')>WhatsApp</option>
            <option value="instagram" @selected(request('channel') === 'instagram')>Instagram</option>
            <option value="messenger" @selected(request('channel') === 'messenger')>Messenger</option>
            <option value="website" @selected(request('channel') === 'website')>Website</option>
        </select>
        <select name="mode" aria-label="Filter by mode" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
            <option value="">All Modes</option>
            @foreach(\App\Services\ConversationService::VALID_MODES as $m)
                <option value="{{ $m }}" @selected(request('mode') === $m)>{{ ucwords(str_replace('_', ' ', $m)) }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg border border-emerald-200 bg-white px-4 py-1.5 text-sm font-medium text-emerald-950 hover:bg-emerald-50 cursor-pointer">Filter</button>
    </form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden flex flex-col lg:sticky lg:top-16 lg:max-h-[calc(100vh-5.5rem)]">
        <div class="px-4 py-3 border-b border-emerald-100 bg-[#F7FCEE] font-semibold text-sm text-emerald-950 shrink-0">Threads ({{ $conversations->count() }})</div>
        <ul class="divide-y divide-emerald-100 flex-1 min-h-0 max-h-[380px] lg:max-h-none overflow-y-auto">
            @forelse($conversations as $c)
                @php
                    $cName = $c->contact?->display_name ?: \App\Services\LeadService::maskPhone($c->contact?->normalized_phone);
                    $cInitial = strtoupper(mb_substr(trim((string) $cName) ?: 'C', 0, 1));
                @endphp
                <li>
                    <a href="{{ route('crm.conversations.index', array_filter(['conv_id' => $c->id, 'channel' => request('channel'), 'mode' => request('mode')])) }}" class="flex items-start gap-3 p-3.5 hover:bg-emerald-50 transition-colors {{ $active && $active->id === $c->id ? 'bg-emerald-50 border-l-4 border-emerald-600' : '' }}">
                        <span class="h-8 w-8 rounded-full bg-emerald-100 text-emerald-950 border border-emerald-200 inline-flex items-center justify-center text-xs font-bold shrink-0 mt-0.5">{{ $cInitial }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="font-medium text-sm text-slate-900 break-words">{{ $cName }}</div>
                            <div class="mt-1 flex flex-wrap gap-1.5 text-[11px] uppercase font-semibold">
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">{{ $c->channel }}</span>
                                <span class="px-2 py-0.5 rounded-full {{ $c->control_mode === 'ai_auto' ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">{{ $c->control_mode }}</span>
                            </div>
                        </div>
                    </a>
                </li>
            @empty
                <li class="p-4 text-sm text-slate-600">No conversations yet. Open a lead to start a thread.</li>
            @endforelse
        </ul>
    </div>

    <div class="lg:col-span-2 bg-white rounded-xl border border-emerald-200 p-4 sm:p-5 flex flex-col min-w-0">
        @if(!$active)
            <div class="text-sm text-slate-600 py-14 text-center">Select a conversation thread to inspect messages and switch AI/Human mode.</div>
        @else
            <div class="flex flex-wrap sm:flex-nowrap items-start justify-between gap-3 pb-3 border-b border-emerald-100 mb-3">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold break-words">{{ $active->contact?->display_name ?: 'Customer' }}</h2>
                    <div class="text-xs text-slate-600 break-words">
                        <span class="uppercase">{{ $active->channel }}</span>
                        · Phone: <span class="font-mono">{{ \App\Services\LeadService::maskPhone($active->contact?->normalized_phone) }}</span>
                        · Email: <span>{{ \App\Services\LeadService::maskEmail($active->contact?->normalized_email) }}</span>
                        · Mode: <span class="font-semibold text-slate-900 uppercase">{{ $active->control_mode }}</span>
                    </div>
                </div>
                @if(!auth()->user()->hasRole('analyst'))
                <form method="post" action="{{ route('crm.conversations.mode', $active->id) }}" class="flex items-center gap-2 shrink-0">
                    @csrf
                    <input type="hidden" name="filter_channel" value="{{ request('channel') }}">
                    <input type="hidden" name="filter_mode" value="{{ request('mode') }}">
                    <select name="control_mode" aria-label="Control Mode" class="rounded border border-slate-300 px-2.5 py-1 text-sm">
                        @foreach(\App\Services\ConversationService::VALID_MODES as $m)
                            @if($m === 'ai_auto' && !auth()->user()->isSupervisorOrAdmin()) @continue @endif
                            <option value="{{ $m }}" @selected($active->control_mode === $m)>{{ ucwords(str_replace('_', ' ', $m)) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1 text-sm hover:bg-slate-50 cursor-pointer whitespace-nowrap">Switch Mode</button>
                </form>
                @endif
            </div>

            <div id="crmMessageThread" class="bg-[#F7FCEE] border border-emerald-100 rounded-xl p-3 sm:p-4 space-y-3 h-[340px] sm:h-[380px] xl:h-[420px] overflow-y-auto mb-3.5">
                @forelse($active->messages as $m)
                    @php
                        $meta = is_string($m->media_metadata_json) ? json_decode($m->media_metadata_json, true) : [];
                        $deliveryCh = $meta['delivery_channel'] ?? null;
                        $emailSubj = $meta['subject'] ?? null;
                    @endphp
                    <div class="max-w-[92%] sm:max-w-[80%] rounded-2xl px-3.5 py-2.5 border text-sm break-words shadow-xs {{ $m->direction === 'outbound' ? 'ml-auto rounded-tr-sm bg-emerald-100/75 border-emerald-200 text-slate-900' : 'mr-auto rounded-tl-sm bg-white border-slate-200 text-slate-900' }}">
                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-600 mb-1">
                            <span class="font-semibold uppercase">{{ $m->sender_type }}</span>
                            @if($deliveryCh)
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-900 uppercase font-semibold">{{ $deliveryCh }}</span>
                            @endif
                            <span>{{ \App\Support\DisplayTime::format($m->created_at) }}</span>
                            <span class="px-1.5 py-0.5 rounded uppercase {{ $m->provider_status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-slate-200 text-slate-700' }}">{{ $m->provider_status }}</span>
                        </div>
                        @if($emailSubj)
                            <div class="text-xs font-semibold text-slate-700 mb-1">Subject: {{ $emailSubj }}</div>
                        @endif
                        <div class="whitespace-pre-wrap break-words">{{ $m->body }}</div>
                        @if($m->provider_status === 'failed' && $m->failure_code)
                            <div class="mt-1 text-xs text-red-700">Error: {{ $m->failure_code }}</div>
                        @endif
                    </div>
                @empty
                    <div class="text-sm text-slate-600 text-center py-8">No messages in this thread yet.</div>
                @endforelse
            </div>

            @if(!auth()->user()->hasRole('analyst'))
            <div class="shrink-0">
            @php
                $hasEmail = !empty($active->contact?->normalized_email);
                $hasPhone = !empty($active->contact?->normalized_phone);
                $canReplyWebsite = $hasEmail || $hasPhone;
                $fallbackChannel = $active->channel === 'website'
                    ? ($hasEmail ? 'email' : ($hasPhone ? 'whatsapp' : ''))
                    : $active->channel;
                $defaultChannel = old('delivery_channel', $fallbackChannel);
                if ($defaultChannel === 'email' && !$hasEmail) {
                    $defaultChannel = $hasPhone ? 'whatsapp' : '';
                } elseif ($defaultChannel === 'whatsapp' && !$hasPhone) {
                    $defaultChannel = $hasEmail ? 'email' : '';
                }
            @endphp

            @if($hasEmail && !$smtpConfigured)
                <div class="mb-2.5 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs text-amber-900">
                    Outbound email is disabled until SMTP settings are configured in your hosting environment.
                </div>
            @endif

            @if($active->channel === 'website' && !$canReplyWebsite)
                <div class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-700">
                    Customer email and phone number are missing. Add contact details on the lead page before sending a reply.
                </div>
            @else
            <form method="post" action="{{ route('crm.conversations.reply', $active->id) }}" id="crmReplyForm" class="space-y-2.5">
                @csrf
                <input type="hidden" name="filter_channel" value="{{ request('channel') }}">
                <input type="hidden" name="filter_mode" value="{{ request('mode') }}">
                <div class="flex flex-wrap items-center gap-4 text-sm">
                    <span class="font-medium text-slate-700">Reply Via:</span>

                    <label class="inline-flex items-center gap-1.5 {{ $hasEmail ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed' }}">
                        <input type="radio" name="delivery_channel" value="email" @checked($defaultChannel === 'email') @disabled(!$hasEmail)>
                        <span>Email</span>
                        @if(!$hasEmail)<span class="text-xs text-slate-500">(no email)</span>@endif
                    </label>

                    <label class="inline-flex items-center gap-1.5 {{ $hasPhone ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed' }}">
                        <input type="radio" name="delivery_channel" value="whatsapp" @checked($defaultChannel === 'whatsapp') @disabled(!$hasPhone)>
                        <span>WhatsApp <span class="text-xs text-slate-500">(Optional{{ !$whatsappActive ? ' · Hold' : '' }})</span></span>
                        @if(!$hasPhone)<span class="text-xs text-slate-500">(no phone)</span>@endif
                    </label>

                    @if($active->channel === 'instagram')
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="radio" name="delivery_channel" value="instagram" @checked($defaultChannel === 'instagram')>
                        <span>Instagram DM <span class="text-xs text-slate-500">({{ ($instagramActive ?? false) ? 'Active' : 'Hold' }})</span></span>
                    </label>
                    @endif

                    @if($active->channel === 'messenger')
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="radio" name="delivery_channel" value="messenger" @checked($defaultChannel === 'messenger')>
                        <span>Facebook Messenger <span class="text-xs text-slate-500">({{ ($messengerActive ?? false) ? 'Active' : 'Hold' }})</span></span>
                    </label>
                    @endif
                </div>

                <div id="emailSubjectWrap" class="{{ $defaultChannel === 'email' ? '' : 'hidden' }}">
                    <input type="text" name="email_subject" aria-label="Email subject" value="{{ old('email_subject', 'Re: Your CuraNutra Inquiry') }}" placeholder="Email Subject" class="w-full rounded border border-slate-300 px-3 py-1.5 text-sm">
                </div>

                <textarea name="reply_text" rows="2" aria-label="Reply message" placeholder="Type your reply..." class="w-full rounded border border-slate-300 p-2.5 text-sm">{{ old('reply_text') }}</textarea>
                <button type="submit" id="replySubmitBtn" class="rounded-lg bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-2 text-sm font-medium cursor-pointer">
                    {{ $defaultChannel === 'email' ? 'Send Email Reply' : ($defaultChannel === 'whatsapp' ? 'Queue WhatsApp Reply' : ($defaultChannel === 'messenger' ? 'Queue Messenger Reply' : ($defaultChannel === 'instagram' ? 'Queue Instagram Reply' : 'Send Reply'))) }}
                </button>
            </form>
            @endif
            </div>
            @endif
        @endif
    </div>
</div>
@endsection
