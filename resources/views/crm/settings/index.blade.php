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
            @php
                $maskedChannelFields = [
                    'whatsapp_waba_id' => 'WABA ID',
                    'whatsapp_phone_id' => 'WA Phone Number ID',
                    'instagram_account_id' => 'Instagram Account ID',
                    'facebook_page_id' => 'Facebook Page ID',
                    'meta_app_id' => 'Meta App ID',
                ];
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($maskedChannelFields as $fieldKey => $fieldLabel)
                    @php
                        $rawVal = (string) old($fieldKey, $cfg[$fieldKey]);
                        $isMasked = trim($rawVal) !== '';
                        $displayVal = $isMasked ? \App\Support\MaskValue::last4($rawVal) : '';
                    @endphp
                    <div>
                        <label for="{{ $fieldKey }}" class="block text-slate-600 mb-1">{{ $fieldLabel }}</label>
                        <div class="relative flex items-center" data-masked-field data-field-label="{{ $fieldLabel }}">
                            <input type="hidden" name="{{ $fieldKey }}" value="{{ $rawVal }}" data-masked-hidden>
                            <input
                                id="{{ $fieldKey }}"
                                type="text"
                                value="{{ $displayVal }}"
                                data-masked-display
                                data-masked-state="{{ $isMasked ? 'masked' : 'revealed' }}"
                                autocomplete="off"
                                spellcheck="false"
                                @if($isMasked) readonly @endif
                                class="w-full rounded border border-slate-300 pl-3 pr-9 py-1.5 font-mono text-xs {{ $isMasked ? 'bg-slate-50 text-slate-700' : 'bg-white text-slate-900' }}"
                            >
                            <button
                                type="button"
                                data-masked-toggle
                                aria-label="{{ $isMasked ? 'Show ' . $fieldLabel : 'Hide ' . $fieldLabel }}"
                                aria-pressed="{{ $isMasked ? 'false' : 'true' }}"
                                title="{{ $isMasked ? 'Show ' . $fieldLabel : 'Hide ' . $fieldLabel }}"
                                class="absolute right-1.5 inline-flex items-center justify-center rounded p-1 text-slate-500 hover:text-slate-800 hover:bg-slate-100 cursor-pointer"
                            >
                                <svg data-eye-open class="h-4 w-4 {{ $isMasked ? '' : 'hidden' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg data-eye-closed class="h-4 w-4 {{ $isMasked ? 'hidden' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 012.563-4.306m3.1-1.928A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a9.97 9.97 0 01-4.132 5.411M3 3l18 18" />
                                </svg>
                            </button>
                        </div>
                    </div>
                @endforeach
                <div><label for="consent_wording_ver" class="block text-slate-600 mb-1">Consent Wording Ver</label><input id="consent_wording_ver" type="text" name="consent_wording_ver" value="{{ old('consent_wording_ver', $cfg['consent_wording_ver']) }}" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
            </div>
            <div><label for="n8n_webhook_base_url" class="block text-slate-600 mb-1">n8n Base URL (Internal or HTTPS)</label><input id="n8n_webhook_base_url" type="url" name="n8n_webhook_base_url" value="{{ old('n8n_webhook_base_url', $cfg['n8n_webhook_base_url']) }}" placeholder="https://n8n.example.com" class="w-full rounded border border-slate-300 px-3 py-1.5"></div>
            <div class="pt-2 space-y-2">
                <label class="flex items-center gap-2"><input type="checkbox" name="flag_ai_auto_send" value="1" @checked($cfg['flag_ai_auto_send'])> Enable AI Auto-Send (Keep OFF until KB & safety tests pass)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="flag_followups_enabled" value="1" @checked($cfg['flag_followups_enabled'])> Enable Automated Follow-up Dispatch</label>
            </div>
            <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-2 font-medium cursor-pointer">Save Settings</button>
        </form>
    </div>

    <div class="space-y-6">
        <div class="bg-white rounded-lg border border-slate-200 p-5 overflow-x-auto">
            <h2 class="text-base font-semibold mb-2">n8n & WordPress Bridge Service Tokens</h2>
            <p class="text-xs text-slate-600 mb-3">Bearer tokens are hashed with SHA-256 and never stored in plaintext.</p>
            <form method="post" action="{{ route('crm.settings.tokens.store') }}" class="flex flex-wrap gap-2 mb-4 text-sm">
                @csrf
                <input type="text" name="name" aria-label="Token name" placeholder="Token Name (e.g. VPS n8n Main)" required class="rounded border border-slate-300 px-3 py-1.5 flex-1 min-w-44">
                <select name="service_type" aria-label="Service type" class="rounded border border-slate-300 px-3 py-1.5">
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
                            <td class="p-2 whitespace-nowrap">{{ \App\Support\DisplayTime::format($t->last_used_at) ?: 'Never' }}</td>
                            <td class="p-2">{{ $t->is_active ? 'Active' : 'Revoked' }}</td>
                            <td class="p-2 text-right">
                                @if($t->is_active)
                                <form method="post" action="{{ route('crm.settings.tokens.revoke', $t->id) }}" data-confirm="Revoke token '{{ $t->name }}'? Any integration using it will immediately fail." data-confirm-label="Revoke">@csrf<button type="submit" class="text-red-700 hover:underline cursor-pointer">Revoke</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-3 text-slate-600">No service tokens generated yet.</td></tr>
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
