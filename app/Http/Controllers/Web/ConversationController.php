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
        ConversationService::applyScope($query, $user);

        $conversations = $query->limit(50)->get();
        $activeId = (int) $request->query('conv_id', $conversations->first()?->id ?? 0);
        $active = $activeId > 0 ? Conversation::query()->with(['contact', 'messages', 'lead'])->find($activeId) : null;

        if ($active && !ConversationService::userCanAccessConversation($user, $active)) {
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

        $conv = Conversation::query()->with(['contact', 'lead', 'assignee'])->findOrFail($id);
        if (!ConversationService::userCanAccessConversation($request->user(), $conv)) {
            abort(403);
        }

        $data = $request->validate([
            'reply_text' => 'required|string|max:4096',
            'delivery_channel' => 'nullable|in:email,whatsapp,instagram,messenger',
            'email_subject' => 'nullable|string|max:190',
            'filter_channel' => 'nullable|string|max:32',
            'filter_mode' => 'nullable|string|max:32',
        ]);

        $routeParams = array_filter([
            'conv_id' => $conv->id,
            'channel' => $data['filter_channel'] ?? null,
            'mode' => $data['filter_mode'] ?? null,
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

            $redirect = redirect()->route('crm.conversations.index', $routeParams);
            if (!$res['ok']) {
                return $redirect->withInput()->with('error', $res['error'] ?? 'Failed to send email reply.');
            }

            $this->markLeadContacted($conv);
            return $redirect->with('success', 'Email reply sent to ' . ($res['to'] ?? 'customer') . '.');
        }

        if ($deliveryChannel === 'whatsapp') {
            if (empty($conv->contact?->normalized_phone)) {
                return redirect()
                    ->route('crm.conversations.index', $routeParams)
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
            $this->markLeadContacted($conv);

            $whatsappActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('whatsapp_phone_id', '') !== '';
            $msg = $whatsappActive
                ? 'WhatsApp reply queued to outbox.'
                : 'WhatsApp reply queued in Outbox (will deliver once WhatsApp API & n8n are enabled).';

            return redirect()->route('crm.conversations.index', $routeParams)->with('success', $msg);
        }

        if ($deliveryChannel === 'messenger') {
            if ($conv->channel !== 'messenger' || empty($conv->provider_conversation_id)) {
                return redirect()
                    ->route('crm.conversations.index', $routeParams)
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
            $this->markLeadContacted($conv);

            $messengerActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('facebook_page_id', '') !== '';
            $msg = $messengerActive
                ? 'Messenger reply queued to outbox.'
                : 'Messenger reply queued in Outbox (will deliver once Facebook Page ID & n8n are configured).';

            return redirect()->route('crm.conversations.index', $routeParams)->with('success', $msg);
        }

        if ($deliveryChannel === 'instagram') {
            if ($conv->channel !== 'instagram' || empty($conv->provider_conversation_id)) {
                return redirect()
                    ->route('crm.conversations.index', $routeParams)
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
            $this->markLeadContacted($conv);

            $instagramActive = Setting::getVal('n8n_webhook_base_url', '') !== '' && Setting::getVal('instagram_account_id', '') !== '';
            $msg = $instagramActive
                ? 'Instagram DM reply queued to outbox.'
                : 'Instagram DM reply queued in Outbox (will deliver once Instagram Account ID & n8n are configured).';

            return redirect()->route('crm.conversations.index', $routeParams)->with('success', $msg);
        }

        $convService->queueOutboundMessage(
            $conv,
            $data['reply_text'],
            'agent',
            $request->user()->id,
            deliveryChannel: $deliveryChannel
        );
        $this->markLeadContacted($conv);

        return redirect()->route('crm.conversations.index', $routeParams)->with('success', 'Reply queued to outbox.');
    }

    public function switchMode(Request $request, int $id, ConversationService $convService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $conv = Conversation::query()->with(['lead', 'assignee'])->findOrFail($id);
        if (!ConversationService::userCanAccessConversation($request->user(), $conv)) {
            abort(403);
        }

        $data = $request->validate([
            'control_mode' => 'required|in:' . implode(',', ConversationService::VALID_MODES),
            'reason' => 'nullable|string|max:190',
            'filter_channel' => 'nullable|string|max:32',
            'filter_mode' => 'nullable|string|max:32',
        ]);

        if ($data['control_mode'] === 'ai_auto' && !$request->user()->isSupervisorOrAdmin()) {
            abort(403, 'Only Admin or Supervisor can enable AI Auto mode.');
        }

        $convService->setControlMode($conv, $data['control_mode'], $request->user()->id, (string) ($data['reason'] ?? ''));

        $routeParams = array_filter([
            'conv_id' => $conv->id,
            'channel' => $data['filter_channel'] ?? null,
            'mode' => $data['filter_mode'] ?? null,
        ]);

        return redirect()->route('crm.conversations.index', $routeParams)->with('success', 'Control mode updated.');
    }

    private function markLeadContacted(Conversation $conv): void
    {
        if (!$conv->lead) {
            return;
        }

        $updates = ['last_activity_at' => now()];
        if (in_array($conv->lead->status, ['new', 'unassigned', 'assigned'], true)) {
            $updates['status'] = 'contacted';
        }
        if (!$conv->lead->first_contacted_at) {
            $updates['first_contacted_at'] = now();
        }
        $conv->lead->update($updates);
    }
}
