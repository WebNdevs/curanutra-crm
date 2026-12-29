<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ServiceToken;
use App\Models\Setting;
use App\Services\AuditService;
use App\Services\EmailReplyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $cfg = [
            'whatsapp_mode' => Setting::getVal('whatsapp_mode', 'cloud_api'),
            'whatsapp_waba_id' => Setting::getVal('whatsapp_waba_id', ''),
            'whatsapp_phone_id' => Setting::getVal('whatsapp_phone_id', ''),
            'instagram_account_id' => Setting::getVal('instagram_account_id', ''),
            'facebook_page_id' => Setting::getVal('facebook_page_id', ''),
            'meta_app_id' => Setting::getVal('meta_app_id', ''),
            'consent_wording_ver' => Setting::getVal('consent_wording_ver', 'v1.0'),
            'n8n_webhook_base_url' => Setting::getVal('n8n_webhook_base_url', ''),
            'flag_ai_auto_send' => (bool) Setting::getVal('flag_ai_auto_send', false),
            'flag_followups_enabled' => (bool) Setting::getVal('flag_followups_enabled', false),
        ];

        $envSecrets = [
            'CN_META_APP_SECRET' => !empty(config('services.meta.app_secret')),
            'CN_META_VERIFY_TOKEN' => !empty(config('services.meta.verify_token')),
            'CN_META_PAGE_ACCESS_TOKEN' => !empty(config('services.meta.page_access_token')),
            'CN_BRIDGE_HMAC_SECRET' => !empty(config('services.bridge.hmac_secret')),
            'CN_WC_CONSUMER_KEY' => !empty(config('services.woocommerce.consumer_key')),
            'MAIL_SMTP' => EmailReplyService::isLiveMailerConfigured(),
        ];

        $tokens = ServiceToken::query()->latest('id')->get();

        return view('crm.settings.index', compact('cfg', 'envSecrets', 'tokens'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'whatsapp_mode' => 'required|in:cloud_api,bsp',
            'whatsapp_waba_id' => 'nullable|string|max:120',
            'whatsapp_phone_id' => 'nullable|string|max:120',
            'instagram_account_id' => 'nullable|string|max:120',
            'facebook_page_id' => 'nullable|string|max:120',
            'meta_app_id' => 'nullable|string|max:120',
            'consent_wording_ver' => 'nullable|string|max:60',
            'n8n_webhook_base_url' => ['nullable', 'url', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if (empty($value)) {
                    return;
                }
                $parts = parse_url((string) $value);
                $scheme = strtolower((string) ($parts['scheme'] ?? ''));
                $host = trim(strtolower((string) ($parts['host'] ?? '')), '[]');
                if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                    $fail('Webhook URL must use a valid http or https address.');
                    return;
                }
                if (str_starts_with($host, '169.254.') || $host === 'metadata.google.internal' || $host === '0.0.0.0' || str_starts_with($host, 'fd00:ec2:')) {
                    $fail('Internal metadata hosts are not allowed for webhook URLs.');
                    return;
                }
                if (app()->isProduction()) {
                    if ($scheme !== 'https') {
                        $fail('Production webhook URLs must use https.');
                        return;
                    }
                    if ($host === 'localhost' || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
                        $fail('Private or loopback addresses are not allowed in production.');
                    }
                }
            }],
        ]);

        $maskedKeys = [
            'whatsapp_waba_id',
            'whatsapp_phone_id',
            'instagram_account_id',
            'facebook_page_id',
            'meta_app_id',
        ];

        foreach ($data as $k => $v) {
            $strVal = (string) ($v ?? '');
            if (in_array($k, $maskedKeys, true) && str_starts_with(trim($strVal), '•')) {
                continue;
            }
            Setting::setVal($k, $strVal);
        }
        Setting::setVal('flag_ai_auto_send', $request->boolean('flag_ai_auto_send'));
        Setting::setVal('flag_followups_enabled', $request->boolean('flag_followups_enabled'));

        AuditService::log('user', $request->user()->id, 'settings.updated', 'settings', null, [
            'flag_ai_auto_send' => $request->boolean('flag_ai_auto_send'),
            'flag_followups_enabled' => $request->boolean('flag_followups_enabled'),
        ]);

        return back()->with('success', 'Channel settings & safety flags saved.');
    }

    public function createToken(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'service_type' => 'required|in:n8n,wordpress_bridge,internal',
        ]);

        $plain = 'cn_' . Str::random(48);
        ServiceToken::query()->create([
            'name' => $data['name'],
            'service_type' => $data['service_type'],
            'token_hash' => hash('sha256', $plain),
            'is_active' => true,
        ]);

        AuditService::log('user', $request->user()->id, 'service_token.created', 'service_token', null, [
            'name' => $data['name'],
            'service_type' => $data['service_type'],
        ]);

        return back()
            ->with('success', 'API token generated. Copy it now — it cannot be retrieved again.')
            ->with('new_token', $plain);
    }

    public function revokeToken(Request $request, int $id): RedirectResponse
    {
        ServiceToken::query()->whereKey($id)->update(['is_active' => false]);
        AuditService::log('user', $request->user()->id, 'service_token.revoked', 'service_token', $id);
        return back()->with('success', 'Service token revoked.');
    }
}
