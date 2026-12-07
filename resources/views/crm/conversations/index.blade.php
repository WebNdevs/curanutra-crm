@extends('layouts.app', ['title' => 'Conversation Inbox — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-4">Conversation Inbox</h1>

<form method="get" action="{{ route('crm.conversations.index') }}" class="flex flex-wrap gap-2 mb-4">
    <select name="channel" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <option value="">All Channels</option>
        <option value="whatsapp" @selected(request('channel') === 'whatsapp')>WhatsApp</option>
        <option value="instagram" @selected(request('channel') === 'instagram')>Instagram</option>
        <option value="website" @selected(request('channel') === 'website')>Website</option>
    </select>
    <select name="mode" class="rounded border border-slate-300 px-3 py-1.5 text-sm">
        <option value="">All Modes</option>
        @foreach(\App\Services\ConversationService::VALID_MODES as $m)
            <option value="{{ $m }}" @selected(request('mode') === $m)>{{ $m }}</option>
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
                    <a href="{{ route('crm.conversations.index', ['conv_id' => $c->id]) }}" class="block p-3.5 hover:bg-emerald-50 {{ $active && $active->id === $c->id ? 'bg-emerald-50 border-l-4 border-emerald-700' : '' }}">
                        <div class="font-medium text-sm">{{ $c->contact?->display_name ?: \App\Services\LeadService::maskPhone($c->contact?->normalized_phone) }}</div>
                        <div class="mt-1 flex gap-1.5 text-[11px] uppercase font-semibold">
                            <span class="px-2 py-0.5 rounded bg-slate-100">{{ $c->channel }}</span>
                            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900">{{ $c->control_mode }}</span>
                        </div>
                    </a>
                </li>
            @empty
                <li class="p-4 text-sm text-slate-500">No conversations yet. Open a lead to start a thread.</li>
            @endforelse
        </ul>
    </div>

    <div class="lg:col-span-2 bg-white rounded-lg border border-slate-200 p-5 flex flex-col">
        @if(!$active)
            <div class="text-sm text-slate-500 py-10 text-center">Select a conversation thread to inspect messages and switch AI/Human mode.</div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b mb-4">
                <div>
                    <h2 class="text-lg font-semibold">{{ $active->contact?->display_name ?: 'Customer' }}</h2>
                    <div class="text-xs text-slate-500 uppercase">{{ $active->channel }} · {{ \App\Services\LeadService::maskPhone($active->contact?->normalized_phone) }} · Mode: <span class="font-semibold text-slate-900">{{ $active->control_mode }}</span></div>
                </div>
                @if(!auth()->user()->hasRole('analyst'))
                <form method="post" action="{{ route('crm.conversations.mode', $active->id) }}" class="flex gap-2">
                    @csrf
                    <select name="control_mode" class="rounded border border-slate-300 px-2.5 py-1 text-sm">
                        @foreach(\App\Services\ConversationService::VALID_MODES as $m)
                            @if($m === 'ai_auto' && !auth()->user()->isSupervisorOrAdmin()) @continue @endif
                            <option value="{{ $m }}" @selected($active->control_mode === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1 text-sm hover:bg-slate-50 cursor-pointer">Switch Mode</button>
                </form>
                @endif
            </div>

            <div class="flex-1 bg-slate-50 rounded-lg p-4 space-y-3 max-h-[420px] overflow-y-auto mb-4">
                @forelse($active->messages as $m)
                    <div class="max-w-[80%] rounded-lg p-3 border text-sm {{ $m->direction === 'outbound' ? 'ml-auto bg-emerald-50 border-emerald-200' : 'mr-auto bg-white border-slate-200' }}">
                        <div class="flex items-center gap-2 text-[11px] text-slate-500 mb-1">
                            <span class="font-semibold uppercase">{{ $m->sender_type }}</span>
                            <span>{{ $m->created_at?->format('Y-m-d H:i') }} UTC</span>
                            <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 uppercase">{{ $m->provider_status }}</span>
                        </div>
                        <div class="whitespace-pre-wrap">{{ $m->body }}</div>
                    </div>
                @empty
                    <div class="text-sm text-slate-500 text-center py-8">No messages in this thread yet.</div>
                @endforelse
            </div>

            @if(!auth()->user()->hasRole('analyst'))
            <form method="post" action="{{ route('crm.conversations.reply', $active->id) }}">
                @csrf
                <textarea name="reply_text" rows="3" placeholder="Type reply (queued into outbox for n8n delivery)..." class="w-full rounded border border-slate-300 p-2.5 text-sm"></textarea>
                <button type="submit" class="mt-2 rounded bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-2 text-sm font-medium cursor-pointer">Queue Agent Reply</button>
            </form>
            @endif
        @endif
    </div>
</div>
@endsection
