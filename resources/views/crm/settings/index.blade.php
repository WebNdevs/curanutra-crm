@extends('layouts.app', ['title' => 'Channel Settings & API — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">Channel Settings, Flags & Service API</h1>

@if(session('new_token'))
    <div class="mb-6 rounded-lg border-2 border-amber-400 bg-amber-50 p-4">
        <div class="font-semibold text-amber-950 text-sm">Copy Your New Service Bearer Token Now (Shown Once Only):</div>
        <code class="block mt-2 bg-white border border-amber-300 rounded px-3 py-2 text-sm font-mono select-all">{{ session('new_token') }}</code>
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-4">Non-Secret Channel Identifiers & Safety Flags</h2>
        <form method="post" action="{{ route('crm.settings.update') }}" class="space-y-3 text-sm">
            @csrf
            <div>
                <label class="block text-slate-600 mb-1">WhatsApp Mode</label>
                <select name="whatsapp_mode" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <option value="cloud_api" @selected($cfg['whatsapp_mode'] === 'cloud_api')>Official Cloud API</option>
                    <option value="bsp" @selected($cfg['whatsapp_mode'] === 'bsp')>Approved BSP</option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-slate-600 mb-1">WABA ID</label><input type="text" name="whatsapp_waba_id" value="{{ $cfg['whatsapp_waba_id'] }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
                <div><label class="block text-slate-600 mb-1">WA Phone Number ID</label><input type="text" name="whatsapp_phone_id" value="{{ $cfg['whatsapp_phone_id'] }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
                <div><label class="block text-slate-600 mb-1">Instagram Account ID</label><input type="text" name="instagram_account_id" value="{{ $cfg['instagram_account_id'] }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
                <div><label class="block text-slate-600 mb-1">Facebook Page ID</label><input type="text" name="facebook_page_id" value="{{ $cfg['facebook_page_id'] }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
                <div><label class="block text-slate-600 mb-1">Meta App ID</label><input type="text" name="meta_app_id" value="{{ $cfg['meta_app_id'] }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
                <div><label class="block text-slate-600 mb-1">Consent Wording Ver</label><input type="text" name="consent_wording_ver" value="{{ $cfg['consent_wording_ver'] }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
            </div>
            <div><label class="block text-slate-600 mb-1">n8n Base URL (Internal or HTTPS)</label><input type="url" name="n8n_webhook_base_url" value="{{ $cfg['n8n_webhook_base_url'] }}" placeholder="http://127.0.0.1:5678" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
            <div class="pt-2 space-y-2">
                <label class="flex items-center gap-2"><input type="checkbox" name="flag_ai_auto_send" value="1" @checked($cfg['flag_ai_auto_send'])> Enable AI Auto-Send (Keep OFF until KB & safety tests pass)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="flag_followups_enabled" value="1" @checked($cfg['flag_followups_enabled'])> Enable Automated Follow-up Dispatch</label>
            </div>
            <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-2 font-medium cursor-pointer">Save Settings</button>
        </form>
    </div>

    <div class="space-y-6">
        <div class="bg-white rounded-lg border border-slate-200 p-5">
            <h2 class="text-base font-semibold mb-2">n8n & WordPress Bridge Service Tokens</h2>
            <p class="text-xs text-slate-500 mb-3">Bearer tokens are hashed with SHA-256 and never stored in plaintext.</p>
            <form method="post" action="{{ route('crm.settings.tokens.store') }}" class="flex gap-2 mb-4 text-sm">
                @csrf
                <input type="text" name="name" placeholder="Token Name (e.g. VPS n8n Main)" required class="rounded border border-slate-300 px-3 py-1.5 flex-1">
                <select name="service_type" class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="n8n">n8n</option>
                    <option value="wordpress_bridge">wordpress_bridge</option>
                    <option value="internal">internal</option>
                </select>
                <button type="submit" class="rounded bg-slate-800 text-white px-3 py-1.5 cursor-pointer">Generate</button>
            </form>
            <table class="w-full text-xs">
                <thead class="bg-slate-50 border-b text-left"><tr><th class="p-2">Name</th><th class="p-2">Type</th><th class="p-2">Last Used</th><th class="p-2">Status</th><th class="p-2"></th></tr></thead>
                <tbody>
                    @forelse($tokens as $t)
                        <tr class="border-b last:border-0">
                            <td class="p-2 font-medium">{{ $t->name }}</td>
                            <td class="p-2">{{ $t->service_type }}</td>
                            <td class="p-2">{{ \App\Support\DisplayTime::format($t->last_used_at) ?: 'Never' }}</td>
                            <td class="p-2">{{ $t->is_active ? 'Active' : 'Revoked' }}</td>
                            <td class="p-2 text-right">
                                @if($t->is_active)
                                <form method="post" action="{{ route('crm.settings.tokens.revoke', $t->id) }}">@csrf<button type="submit" class="text-red-700 hover:underline cursor-pointer">Revoke</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-3 text-slate-500">No service tokens generated yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg border border-slate-200 p-5">
            <h2 class="text-base font-semibold mb-2">Environment Secrets Status (.env)</h2>
            <table class="w-full text-xs">
                @foreach($envSecrets as $key => $set)
                    <tr class="border-b last:border-0">
                        <td class="py-2 font-mono">{{ $key }}</td>
                        <td class="py-2 text-right"><span class="px-2 py-0.5 rounded font-semibold {{ $set ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">{{ $set ? 'Configured' : 'Not Set' }}</span></td>
                    </tr>
                @endforeach
            </table>
        </div>
    </div>
</div>
@endsection
