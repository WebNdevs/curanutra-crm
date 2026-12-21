@extends('layouts.app', ['title' => 'Lead #' . $lead->id . ' — CuraNutra CRM'])

@section('content')
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-semibold text-slate-900">Lead #{{ $lead->id }} — {{ $lead->contact?->display_name ?: 'Unnamed' }}</h1>
    <a href="{{ route('crm.leads.index') }}" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm hover:bg-slate-50">Back to Inbox</a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5 space-y-5">
        <div>
            <h2 class="text-base font-semibold mb-3">Contact, Owner & Attribution</h2>
            <dl class="grid grid-cols-3 gap-y-2 text-sm">
                <dt class="text-slate-500">Name</dt><dd class="col-span-2 font-medium">{{ $lead->contact?->display_name ?: '—' }}</dd>
                <dt class="text-slate-500">Phone</dt><dd class="col-span-2 font-mono">{{ $lead->contact?->normalized_phone ?: '—' }}</dd>
                <dt class="text-slate-500">Email</dt><dd class="col-span-2">{{ $lead->contact?->normalized_email ?: '—' }}</dd>
                <dt class="text-slate-500">Channel</dt><dd class="col-span-2">{{ $lead->source_channel }}</dd>
                <dt class="text-slate-500">Owner</dt><dd class="col-span-2 font-medium">{{ $lead->owner?->name ?: 'Unassigned' }}</dd>
                <dt class="text-slate-500">Status</dt><dd class="col-span-2"><span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-900 uppercase">{{ $lead->status }}</span></dd>
                <dt class="text-slate-500">UTM / Campaign</dt><dd class="col-span-2 text-xs text-slate-600">{{ $lead->utm_source ?: '—' }} / {{ $lead->utm_campaign ?: $lead->campaign_id ?: '—' }}</dd>
            </dl>
        </div>

        @if(!auth()->user()->hasRole('analyst'))
        <div class="border-t pt-4">
            <h3 class="text-sm font-semibold mb-2">Edit Contact Details</h3>
            <form method="post" action="{{ route('crm.leads.contact', $lead->id) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                @csrf
                <input type="text" name="display_name" value="{{ old('display_name', $lead->contact?->display_name) }}" placeholder="Customer Name" maxlength="190" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                <input type="text" name="phone" value="{{ old('phone', $lead->contact?->normalized_phone) }}" placeholder="Phone (+91...)" maxlength="64" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                <input type="email" name="email" value="{{ old('email', $lead->contact?->normalized_email) }}" placeholder="Email" maxlength="190" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                <div class="sm:col-span-3">
                    <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-slate-50 cursor-pointer">Save Contact</button>
                </div>
            </form>
        </div>

        <form method="post" action="{{ route('crm.leads.conversation', $lead->id) }}">
            @csrf
            <input type="hidden" name="channel" value="{{ in_array($lead->source_channel, ['whatsapp','instagram','messenger','website']) ? $lead->source_channel : 'whatsapp' }}">
            <button type="submit" class="rounded bg-slate-800 hover:bg-slate-900 text-white px-3.5 py-2 text-sm cursor-pointer">Open / Start Conversation Thread</button>
        </form>

        <div class="border-t pt-4">
            <h3 class="text-sm font-semibold mb-2">Update Lead Status</h3>
            <form method="post" action="{{ route('crm.leads.status', $lead->id) }}" class="flex flex-wrap gap-2">
                @csrf
                <select name="status" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                    @foreach(\App\Services\LeadService::VALID_STATUSES as $st)
                        <option value="{{ $st }}" @selected($lead->status === $st)>{{ $st }}</option>
                    @endforeach
                </select>
                <input type="text" name="loss_reason" value="{{ $lead->loss_reason }}" placeholder="Loss reason (if lost)" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm flex-1">
                <button type="submit" class="rounded bg-emerald-800 text-white px-3.5 py-1.5 text-sm cursor-pointer">Save Status</button>
            </form>
        </div>
        @endif

        @if(auth()->user()->isSupervisorOrAdmin())
        <div class="border-t pt-4 space-y-2">
            <h3 class="text-sm font-semibold">Assignment (Round Robin / Manual)</h3>
            <form method="post" action="{{ route('crm.leads.assign', $lead->id) }}" class="flex gap-2">
                @csrf
                <input type="hidden" name="mode" value="round_robin">
                <input type="text" name="routing_group" value="default" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm w-32">
                <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm hover:bg-slate-50 cursor-pointer">Auto-Assign (Round Robin)</button>
            </form>
            <form method="post" action="{{ route('crm.leads.assign', $lead->id) }}" class="flex flex-wrap gap-2">
                @csrf
                <input type="hidden" name="mode" value="manual">
                <select name="target_user_id" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                    @foreach($staff as $u)
                        <option value="{{ $u->id }}" @selected((int)$lead->owner_user_id === (int)$u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="reason" placeholder="Reason" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm flex-1">
                <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm hover:bg-slate-50 cursor-pointer">Assign User</button>
            </form>
        </div>
        @endif
    </div>

    <div class="bg-white rounded-lg border border-slate-200 p-5 space-y-5">
        <div>
            <h2 class="text-base font-semibold mb-2">Internal Notes</h2>
            @if(!auth()->user()->hasRole('analyst'))
            <form method="post" action="{{ route('crm.leads.notes', $lead->id) }}" class="mb-3">
                @csrf
                <textarea name="note" rows="2" placeholder="Add internal note..." class="w-full rounded border border-slate-300 p-2 text-sm"></textarea>
                <button type="submit" class="mt-1.5 rounded border border-slate-300 bg-white px-3 py-1 text-xs font-medium hover:bg-slate-50 cursor-pointer">Add Note</button>
            </form>
            @endif
            <ul class="divide-y text-sm">
                @forelse($lead->notes as $n)
                    <li class="py-2">
                        <div class="text-xs text-slate-400">{{ $n->author?->name ?? 'System' }} · {{ \App\Support\DisplayTime::format($n->created_at) }}</div>
                        <div class="mt-0.5">{{ $n->note }}</div>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">No notes yet.</li>
                @endforelse
            </ul>
        </div>

        <div class="border-t pt-4">
            <h2 class="text-base font-semibold mb-2">Consent Records</h2>
            @if(!auth()->user()->hasRole('analyst'))
            <form method="post" action="{{ route('crm.leads.consents', $lead->id) }}" class="flex flex-wrap gap-2 mb-3">
                @csrf
                <select name="channel" class="rounded border border-slate-300 px-2 py-1 text-xs">
                    <option value="whatsapp">whatsapp</option><option value="instagram">instagram</option><option value="messenger">messenger</option><option value="website">website</option>
                </select>
                <select name="purpose" class="rounded border border-slate-300 px-2 py-1 text-xs">
                    <option value="service">service</option><option value="follow_up">follow_up</option><option value="marketing">marketing</option>
                </select>
                <select name="status" class="rounded border border-slate-300 px-2 py-1 text-xs">
                    <option value="granted">granted</option><option value="withdrawn">withdrawn</option><option value="not_granted">not_granted</option>
                </select>
                <input type="text" name="wording_version" value="v1.0" class="rounded border border-slate-300 px-2 py-1 text-xs w-16">
                <button type="submit" class="rounded border border-slate-300 px-2.5 py-1 text-xs cursor-pointer">Record</button>
            </form>
            @endif
            <ul class="divide-y text-xs">
                @forelse($lead->contact?->consents ?? [] as $cs)
                    <li class="py-1.5">{{ $cs->channel }} / {{ $cs->purpose }} — <span class="font-semibold uppercase">{{ $cs->status }}</span> ({{ \App\Support\DisplayTime::format($cs->created_at) }})</li>
                @empty
                    <li class="py-1.5 text-slate-500">No consent records yet.</li>
                @endforelse
            </ul>
        </div>

        <div class="border-t pt-4">
            <h2 class="text-base font-semibold mb-2">Linked WooCommerce Orders</h2>
            @if(!empty($lead->converted_order_id))
                <div class="text-xs font-medium text-emerald-800 mb-2">Converted Order ID: #{{ $lead->converted_order_id }}</div>
            @endif
            <ul class="divide-y text-xs">
                @forelse($wcOrders ?? [] as $order)
                    <li class="py-1.5">Order #{{ $order['id'] ?? '' }} · <span class="uppercase font-semibold">{{ $order['status'] ?? '' }}</span> · ₹{{ $order['total'] ?? '' }}</li>
                @empty
                    <li class="py-1.5 text-slate-500">No live WooCommerce orders matched (or store keys not set).</li>
                @endforelse
            </ul>
        </div>

        <div class="border-t pt-4">
            <h2 class="text-base font-semibold mb-2">Assignment History</h2>
            <ul class="divide-y text-xs">
                @forelse($lead->assignments as $as)
                    <li class="py-1.5"><span class="font-semibold">{{ $as->assignment_type }}</span> → {{ $as->assignee?->name ?: 'Unassigned' }} ({{ $as->reason }} · {{ \App\Support\DisplayTime::format($as->created_at) }})</li>
                @empty
                    <li class="py-1.5 text-slate-500">No assignments yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
