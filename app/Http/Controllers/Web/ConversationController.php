<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Setting;
use App\Services\ConversationService;
use App\Services\EmailReplyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConversationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = Conversation::query()->with('contact')->orderByDesc('last_message_at')->orderByDesc('id');

        if ($channel = $request->query('channel')) {
            $query->where('channel', (string) $channel);
        }
        if ($mode = $request->query('mode')) {
            $query->where('control_mode', (string) $mode);
        }
        if (!$user->isSupervisorOrAdmin() && !$user->hasRole('analyst')) {
            $query->where('assigned_user_id', $user->id);
        }

        $conversations = $query->limit(50)->get();
        $activeId = (int) $request->query('conv_id', $conversations->first()?->id ?? 0);
        $active = $activeId > 0 ? Conversation::query()->with(['contact', 'messages'])->find($activeId) : null;

        if ($active && !$user->isSupervisorOrAdmin() && !$user->hasRole('analyst') && (int) $active->assigned_user_id !== (int) $user->id) {
            abort(403);
        }

        $smtpConfigured = EmailReplyService::isLiveMailerConfigured();
        $whatsappActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('whatsapp_phone_id', '') !== '';
        $messengerActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('facebook_page_id', '') !== '';
        $instagramActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('instagram_account_id', '') !== '';

        return view('crm.conversations.index', compact('conversations', 'active', 'smtpConfigured', 'whatsappActive', 'messengerActive', 'instagramActive'));
    }

    public function reply(
        Request $request,
        int $id,
        ConversationService $convService,
        EmailReplyService $emailReplyService
    ): RedirectResponse {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $conv = Conversation::query()->with('contact')->findOrFail($id);
        if (!$request->user()->isSupervisorOrAdmin() && (int) $conv->assigned_user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $data = $request->validate([
            'reply_text' => 'required|string|max:4096',
            'delivery_channel' => 'nullable|in:email,whatsapp,instagram,messenger',
            'email_subject' => 'nullable|string|max:190',
        ]);

        $defaultChannel = $conv->channel === 'website' ? 'email' : $conv->channel;
        $deliveryChannel = (string) ($data['delivery_channel'] ?: $defaultChannel);

        if ($deliveryChannel === 'email') {
            $res = $emailReplyService->sendConversationReply(
                $conv,
                $data['reply_text'],
                $data['email_subject'] ?? null,
                $request->user()->id
            );

            $redirect = redirect()->route('crm.conversations.index', ['conv_id' => $conv->id]);
            if (!$res['ok']) {
                return $redirect->withInput()->with('error', $res['error'] ?? 'Failed to send email reply.');
            }

            return $redirect->with('success', 'Email reply sent to ' . ($res['to'] ?? 'customer') . '.');
        }

        if ($deliveryChannel === 'whatsapp') {
            if (empty($conv->contact?->normalized_phone)) {
                return redirect()
                    ->route('crm.conversations.index', ['conv_id' => $conv->id])
                    ->withInput()
                    ->with('error', 'Customer phone number is missing for WhatsApp reply.');
            }

            $convService->queueOutboundMessage(
                $conv,
                $data['reply_text'],
                'agent',
                $request->user()->id,
                deliveryChannel: 'whatsapp'
            );

            $whatsappActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('whatsapp_phone_id', '') !== '';
            $msg = $whatsappActive
                ? 'WhatsApp reply queued to outbox.'
                : 'WhatsApp reply queued in Outbox (will deliver once WhatsApp API & n8n are enabled).';

            return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', $msg);
        }

        if ($deliveryChannel === 'messenger') {
            if ($conv->channel !== 'messenger' || empty($conv->provider_conversation_id)) {
                return redirect()
                    ->route('crm.conversations.index', ['conv_id' => $conv->id])
                    ->withInput()
                    ->with('error', 'Messenger replies require a Messenger conversation with a valid PSID.');
            }

            $convService->queueOutboundMessage(
                $conv,
                $data['reply_text'],
                'agent',
                $request->user()->id,
                deliveryChannel: 'messenger'
            );

            $messengerActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('facebook_page_id', '') !== '';
            $msg = $messengerActive
                ? 'Messenger reply queued to outbox.'
                : 'Messenger reply queued in Outbox (will deliver once Facebook Page ID & n8n are configured).';

            return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', $msg);
        }

        if ($deliveryChannel === 'instagram') {
            if ($conv->channel !== 'instagram' || empty($conv->provider_conversation_id)) {
                return redirect()
                    ->route('crm.conversations.index', ['conv_id' => $conv->id])
                    ->withInput()
                    ->with('error', 'Instagram DM replies require an Instagram conversation with a valid IGSID.');
            }

            $convService->queueOutboundMessage(
                $conv,
                $data['reply_text'],
                'agent',
                $request->user()->id,
                deliveryChannel: 'instagram'
            );

            $instagramActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('instagram_account_id', '') !== '';
            $msg = $instagramActive
                ? 'Instagram DM reply queued to outbox.'
                : 'Instagram DM reply queued in Outbox (will deliver once Instagram Account ID & n8n are configured).';

            return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', $msg);
        }

        $convService->queueOutboundMessage(
            $conv,
            $data['reply_text'],
            'agent',
            $request->user()->id,
            deliveryChannel: $deliveryChannel
        );

        return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', 'Reply queued to outbox.');
    }

    public function switchMode(Request $request, int $id, ConversationService $convService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $conv = Conversation::query()->findOrFail($id);
        if (!$request->user()->isSupervisorOrAdmin() && (int) $conv->assigned_user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $data = $request->validate([
            'control_mode' => 'required|in:' . implode(',', ConversationService::VALID_MODES),
            'reason' => 'nullable|string|max:190',
        ]);

        if ($data['control_mode'] === 'ai_auto' && !$request->user()->isSupervisorOrAdmin()) {
            abort(403, 'Only Admin or Supervisor can enable AI Auto mode.');
        }

        $convService->setControlMode($conv, $data['control_mode'], $request->user()->id, (string) ($data['reason'] ?? ''));

        return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', 'Control mode updated.');
    }
}
