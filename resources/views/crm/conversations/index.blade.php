@extends('layouts.app', ['title' => 'Conversation Inbox — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-4">Conversation Inbox</h1>

<form method="get" action="{{ route('crm.conversations.index') }}" class="flex flex-wrap gap-2 mb-4">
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
    <button type="submit" class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm cursor-pointer">Filter</button>
</form>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="bg-white rounded-lg border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 border-b bg-slate-50 font-semibold text-sm">Threads</div>
        <ul class="divide-y max-h-[600px] overflow-y-auto">
            @forelse($conversations as $c)
                <li>
                    <a href="{{ route('crm.conversations.index', array_filter(['conv_id' => $c->id, 'channel' => request('channel'), 'mode' => request('mode')])) }}" class="block p-3.5 hover:bg-emerald-50 {{ $active && $active->id === $c->id ? 'bg-emerald-50 border-l-4 border-emerald-700' : '' }}">
                        <div class="font-medium text-sm break-words">{{ $c->contact?->display_name ?: \App\Services\LeadService::maskPhone($c->contact?->normalized_phone) }}</div>
                        <div class="mt-1 flex flex-wrap gap-1.5 text-[11px] uppercase font-semibold">
                            <span class="px-2 py-0.5 rounded bg-slate-100">{{ $c->channel }}</span>
                            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900">{{ $c->control_mode }}</span>
                        </div>
                    </a>
                </li>
            @empty
                <li class="p-4 text-sm text-slate-600">No conversations yet. Open a lead to start a thread.</li>
            @endforelse
        </ul>
    </div>

    <div class="lg:col-span-2 bg-white rounded-lg border border-slate-200 p-4 sm:p-5 flex flex-col min-w-0">
        @if(!$active)
            <div class="text-sm text-slate-600 py-10 text-center">Select a conversation thread to inspect messages and switch AI/Human mode.</div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b mb-4">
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
                <form method="post" action="{{ route('crm.conversations.mode', $active->id) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <input type="hidden" name="filter_channel" value="{{ request('channel') }}">
                    <input type="hidden" name="filter_mode" value="{{ request('mode') }}">
                    <select name="control_mode" aria-label="Control Mode" class="rounded border border-slate-300 px-2.5 py-1 text-sm">
                        @foreach(\App\Services\ConversationService::VALID_MODES as $m)
                            @if($m === 'ai_auto' && !auth()->user()->isSupervisorOrAdmin()) @continue @endif
                            <option value="{{ $m }}" @selected($active->control_mode === $m)>{{ ucwords(str_replace('_', ' ', $m)) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1 text-sm hover:bg-slate-50 cursor-pointer">Switch Mode</button>
                </form>
                @endif
            </div>

            <div id="crmMessageThread" class="flex-1 bg-slate-50 rounded-lg p-3 sm:p-4 space-y-3 max-h-[420px] overflow-y-auto mb-4">
                @forelse($active->messages as $m)
                    @php
                        $meta = is_string($m->media_metadata_json) ? json_decode($m->media_metadata_json, true) : [];
                        $deliveryCh = $meta['delivery_channel'] ?? null;
                        $emailSubj = $meta['subject'] ?? null;
                    @endphp
                    <div class="max-w-[92%] sm:max-w-[80%] rounded-lg p-3 border text-sm break-words {{ $m->direction === 'outbound' ? 'ml-auto bg-emerald-50 border-emerald-200' : 'mr-auto bg-white border-slate-200' }}">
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
                <div class="mb-3 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                    Outbound email is disabled until SMTP settings are configured in your hosting environment.
                </div>
            @endif

            @if($active->channel === 'website' && !$canReplyWebsite)
                <div class="rounded border border-slate-300 bg-slate-50 px-3 py-2.5 text-xs text-slate-700">
                    Customer email and phone number are missing. Add contact details on the lead page before sending a reply.
                </div>
            @else
            <form method="post" action="{{ route('crm.conversations.reply', $active->id) }}" id="crmReplyForm" class="space-y-3">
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

                <textarea name="reply_text" rows="3" aria-label="Reply message" placeholder="Type your reply..." class="w-full rounded border border-slate-300 p-2.5 text-sm">{{ old('reply_text') }}</textarea>
                <button type="submit" id="replySubmitBtn" class="rounded bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-2 text-sm font-medium cursor-pointer">
                    {{ $defaultChannel === 'email' ? 'Send Email Reply' : ($defaultChannel === 'whatsapp' ? 'Queue WhatsApp Reply' : ($defaultChannel === 'messenger' ? 'Queue Messenger Reply' : ($defaultChannel === 'instagram' ? 'Queue Instagram Reply' : 'Send Reply'))) }}
                </button>
            </form>
            @endif
            @endif
        @endif
    </div>
</div>
@endsection
