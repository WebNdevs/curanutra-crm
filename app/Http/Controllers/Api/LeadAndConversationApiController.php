<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChannelIdentity;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiSafetyGuardService;
use App\Services\AssignmentService;
use App\Services\AuditService;
use App\Services\ConversationService;
use App\Services\FollowupService;
use App\Services\LeadService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeadAndConversationApiController extends Controller
{
    public function listLeads(Request $request): JsonResponse
    {
        $query = Lead::query()->with('contact')->latest('id');

        if ($status = $request->query('status')) {
            $query->where('status', (string) $status);
        }
        if ($source = $request->query('source_channel')) {
            $query->where('source_channel', (string) $source);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        return response()->json($query->paginate($perPage));
    }

    public function createLead(
        Request $request,
        LeadService $leadService,
        AssignmentService $assignmentService
    ): JsonResponse {
        $data = $request->validate([
            'source_channel' => 'required|in:whatsapp,instagram,facebook_lead_ads,messenger,website,manual,other',
            'source_external_id' => 'nullable|string|max:190',
            'name' => 'nullable|string|max:190',
            'phone' => 'nullable|string|max:64',
            'email' => 'nullable|email|max:190',
            'preferred_language' => 'nullable|in:hi,en,hinglish,auto',
            'utm_source' => 'nullable|string|max:120',
            'utm_medium' => 'nullable|string|max:120',
            'utm_campaign' => 'nullable|string|max:190',
            'page_id' => 'nullable|string|max:190',
            'campaign_id' => 'nullable|string|max:190',
            'ad_id' => 'nullable|string|max:190',
            'form_id' => 'nullable|string|max:190',
            'initial_note' => 'nullable|string|max:4000',
            'routing_group' => 'nullable|string|max:100',
            'auto_assign' => 'nullable|boolean',
        ]);

        if (empty($data['source_external_id']) && $request->header('Idempotency-Key')) {
            $data['source_external_id'] = Str::limit((string) $request->header('Idempotency-Key'), 190, '');
        }

        try {
            $res = $leadService->createLead($data, null);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'code' => 'validation_error',
                'message' => $e->getMessage(),
                'retryable' => false,
            ], 422);
        }
        $lead = $res['lead'];
        $shouldAutoAssign = (bool) ($data['auto_assign'] ?? ($data['source_channel'] === 'website'));

        if ($res['created'] && $shouldAutoAssign && !$lead->owner_user_id) {
            $assignmentService->assignRoundRobin($lead->id, (string) ($data['routing_group'] ?? 'default'), null);
            $lead->refresh();
        }

        $conversationId = null;
        if ($res['created'] && $data['source_channel'] === 'website') {
            $conv = $this->syncWebsiteLeadToConversation($lead, (string) ($data['initial_note'] ?? ''));
            $conversationId = $conv->id;
        }

        return response()->json([
            'lead_id' => $lead->id,
            'contact_id' => $lead->contact_id,
            'conversation_id' => $conversationId,
            'assigned_user_id' => $lead->owner_user_id,
            'created' => $res['created'],
            'status' => $lead->status,
        ], $res['created'] ? 201 : 200);
    }

    private function syncWebsiteLeadToConversation(Lead $lead, string $initialNote): Conversation
    {
        $lead->loadMissing('contact');

        $conv = Conversation::query()
            ->where('contact_id', $lead->contact_id)
            ->where('channel', 'website')
            ->latest('id')
            ->first();

        if (!$conv) {
            $conv = Conversation::query()->create([
                'contact_id' => $lead->contact_id,
                'lead_id' => $lead->id,
                'channel' => 'website',
                'status' => 'waiting_team',
                'control_mode' => 'human',
                'assigned_user_id' => $lead->owner_user_id,
            ]);
        }

        $msgKey = 'web-lead-' . $lead->id;
        if (!Message::query()->where('idempotency_key', $msgKey)->exists()) {
            $body = trim($initialNote) !== ''
                ? trim($initialNote)
                : ('New website inquiry from ' . ($lead->contact?->display_name ?: 'Customer'));

            DB::transaction(function () use ($conv, $lead, $msgKey, $body): void {
                $now = now();
                Message::query()->create([
                    'conversation_id' => $conv->id,
                    'idempotency_key' => $msgKey,
                    'direction' => 'inbound',
                    'sender_type' => 'customer',
                    'message_type' => 'text',
                    'body' => $body,
                    'provider_status' => 'received',
                ]);

                $conv->update([
                    'lead_id' => $lead->id,
                    'assigned_user_id' => $conv->assigned_user_id ?: $lead->owner_user_id,
                    'status' => 'waiting_team',
                    'last_inbound_at' => $now,
                    'last_message_at' => $now,
                ]);
            });
        }

        return $conv->fresh();
    }

    public function showLead(int $id): JsonResponse
    {
        $lead = Lead::query()->with(['contact', 'notes', 'assignments'])->find($id);
        if (!$lead) {
            return response()->json(['code' => 'not_found', 'message' => 'Lead not found.'], 404);
        }
        return response()->json($lead);
    }

    public function updateLead(Request $request, int $id, LeadService $leadService): JsonResponse
    {
        $lead = Lead::query()->find($id);
        if (!$lead) {
            return response()->json(['code' => 'not_found', 'message' => 'Lead not found.'], 404);
        }

        $data = $request->validate([
            'status' => 'nullable|in:' . implode(',', LeadService::VALID_STATUSES),
            'loss_reason' => 'nullable|string|max:190',
            'converted_order_id' => 'nullable|integer|min:1',
        ]);

        if (!empty($data['status'])) {
            $res = $leadService->updateStatus($lead, $data['status'], null, (string) ($data['loss_reason'] ?? ''));
            if (!$res['ok']) {
                return response()->json(['code' => 'invalid_transition', 'message' => $res['error'] ?? 'Failed.'], 400);
            }
        }

        if (!empty($data['converted_order_id'])) {
            $lead->converted_order_id = (int) $data['converted_order_id'];
            $lead->save();
        }

        return response()->json(['ok' => true, 'lead' => $lead->fresh()]);
    }

    public function assignLead(Request $request, int $id, AssignmentService $assignmentService): JsonResponse
    {
        $lead = Lead::query()->find($id);
        if (!$lead) {
            return response()->json(['code' => 'not_found', 'message' => 'Lead not found.'], 404);
        }

        $data = $request->validate([
            'mode' => 'nullable|in:round_robin,manual',
            'routing_group' => 'nullable|string|max:100',
            'user_id' => 'nullable|integer|exists:users,id',
            'reason' => 'nullable|string|max:190',
        ]);

        if (($data['mode'] ?? 'round_robin') === 'manual' && !empty($data['user_id'])) {
            $targetUser = User::query()->whereKey((int) $data['user_id'])->where('is_active', true)->where('role', '!=', 'analyst')->first();
            if (!$targetUser) {
                return response()->json(['code' => 'invalid_target_user', 'message' => 'Target user is inactive or read-only.'], 422);
            }
            $assignmentService->assignManual($lead, (int) $data['user_id'], null, (string) ($data['reason'] ?? 'api_manual'));
            return response()->json(['ok' => true, 'assigned_user_id' => (int) $data['user_id']]);
        }

        $res = $assignmentService->assignRoundRobin($id, (string) ($data['routing_group'] ?? 'default'), null);
        return response()->json($res, $res['ok'] ? 200 : 409);
    }

    public function getMessages(int $id): JsonResponse
    {
        $conv = Conversation::query()->with('contact')->find($id);
        if (!$conv) {
            return response()->json(['code' => 'not_found', 'message' => 'Conversation not found.'], 404);
        }

        $recent = $conv->messages()->reorder('id', 'desc')->limit(50)->get()->reverse()->values();
        $conv->setRelation('messages', $recent);

        return response()->json($conv);
    }

    /**
     * One-shot inbound resolver for n8n (WhatsApp / Instagram):
     * Resolves Contact + Lead + Conversation, stores inbound message idempotently,
     * applies STOP/opt-out suppression, and returns control_mode for AI routing.
     */
    public function resolveInbound(
        Request $request,
        LeadService $leadService,
        ConversationService $convService,
        AssignmentService $assignmentService,
        FollowupService $followupService
    ): JsonResponse {
        $data = $request->validate([
            'channel' => 'required|in:whatsapp,instagram,messenger,website',
            'external_user_id' => 'required|string|max:190',
            'provider_account_id' => 'nullable|string|max:190',
            'provider_message_id' => 'required|string|max:190',
            'name' => 'nullable|string|max:190',
            'phone' => 'nullable|string|max:32',
            'message_type' => 'nullable|string|max:40',
            'text' => 'nullable|string|max:8000',
        ]);

        $msgKey = $data['channel'] . '-' . $data['provider_message_id'];
        $existingMsg = Message::query()->where('idempotency_key', $msgKey)->first();
        if ($existingMsg) {
            $conv = Conversation::query()->find($existingMsg->conversation_id);
            return response()->json([
                'duplicate' => true,
                'conversation_id' => $conv?->id,
                'lead_id' => $conv?->lead_id,
                'contact_id' => $conv?->contact_id,
                'message_id' => $existingMsg->id,
                'control_mode' => $conv?->control_mode ?? 'human',
                'ai_auto_send_enabled' => (bool) Setting::getVal('flag_ai_auto_send', false),
                'opt_out' => false,
            ], 200);
        }

        $resolvedName = $data['name'] ?? null;
        if (empty($resolvedName) && empty($data['phone']) && $data['channel'] === 'messenger') {
            $resolvedName = 'Messenger User ' . Str::substr($data['external_user_id'], -6);
        } elseif (empty($resolvedName) && empty($data['phone']) && $data['channel'] === 'instagram') {
            $resolvedName = 'Instagram User ' . Str::substr($data['external_user_id'], -6);
        }

        $leadRes = $leadService->createLead([
            'source_channel' => $data['channel'],
            'source_external_id' => $data['channel'] . '_' . $data['external_user_id'],
            'page_id' => in_array($data['channel'], ['messenger', 'instagram'], true) ? ($data['provider_account_id'] ?? null) : null,
            'name' => $resolvedName,
            'phone' => $data['phone'] ?? ($data['channel'] === 'whatsapp' ? $data['external_user_id'] : null),
        ], null);

        $lead = $leadRes['lead'];
        LeadService::upgradePlaceholderName($lead->contact, $data['name'] ?? null);

        if ($leadRes['created'] && !$lead->owner_user_id) {
            $assignmentService->assignRoundRobin($lead->id, 'default', null);
            $lead->refresh();
        }

        try {
            ChannelIdentity::query()->firstOrCreate(
                [
                    'channel' => $data['channel'],
                    'provider_account_id' => trim((string) ($data['provider_account_id'] ?? '')),
                    'external_user_id' => $data['external_user_id'],
                ],
                [
                    'contact_id' => $lead->contact_id,
                    'verified_at' => now(),
                    'created_at' => now(),
                ]
            );
        } catch (UniqueConstraintViolationException) {
            // Safe ignore under parallel burst for the same external user.
        }

        $conv = Conversation::query()
            ->where('contact_id', $lead->contact_id)
            ->where('channel', $data['channel'])
            ->latest('id')
            ->first();

        if (!$conv) {
            $conv = Conversation::query()->create([
                'contact_id' => $lead->contact_id,
                'lead_id' => $lead->id,
                'channel' => $data['channel'],
                'provider_conversation_id' => $data['external_user_id'],
                'status' => 'waiting_team',
                'control_mode' => (bool) Setting::getVal('flag_ai_auto_send', false) ? 'ai_auto' : 'ai_draft',
                'assigned_user_id' => $lead->owner_user_id,
            ]);
        } elseif (empty($conv->provider_conversation_id)) {
            $conv->update(['provider_conversation_id' => $data['external_user_id']]);
        }

        try {
            $msg = DB::transaction(function () use ($conv, $data, $msgKey) {
                $now = now();
                $m = Message::query()->create([
                    'conversation_id' => $conv->id,
                    'provider_message_id' => $data['provider_message_id'],
                    'idempotency_key' => $msgKey,
                    'direction' => 'inbound',
                    'sender_type' => 'customer',
                    'message_type' => $data['message_type'] ?? 'text',
                    'body' => $data['text'] ?? '',
                    'provider_status' => 'received',
                ]);

                $conv->update([
                    'status' => 'waiting_team',
                    'last_inbound_at' => $now,
                    'last_message_at' => $now,
                ]);

                return $m;
            });
        } catch (UniqueConstraintViolationException) {
            $dupMsg = Message::query()->where('idempotency_key', $msgKey)->firstOrFail();
            return response()->json([
                'duplicate' => true,
                'conversation_id' => $dupMsg->conversation_id,
                'lead_id' => $lead->id,
                'contact_id' => $lead->contact_id,
                'message_id' => $dupMsg->id,
                'control_mode' => $conv->control_mode,
                'ai_auto_send_enabled' => (bool) Setting::getVal('flag_ai_auto_send', false),
                'opt_out' => false,
            ], 200);
        }

        $bodyLower = strtolower(trim((string) ($data['text'] ?? '')));
        $isOptOut = $bodyLower !== '' && preg_match(
            '/^(?:please\s+)?(?:stop|unsubscribe|opt[\s-]*out|band\s*karo|mat\s*bhejo)(?:[\s!.,]+(?:please|me|bhai|yaar|now|messages?))?[\s!.,]*$/iu',
            $bodyLower
        ) === 1;
        if ($isOptOut) {
            $followupService->cancelOnOptOut((int) $lead->contact_id, $data['channel']);
            $convService->setControlMode($conv, 'paused', null, 'customer_opt_out');
            $conv->refresh();
        }

        return response()->json([
            'duplicate' => false,
            'conversation_id' => $conv->id,
            'lead_id' => $lead->id,
            'contact_id' => $lead->contact_id,
            'message_id' => $msg->id,
            'control_mode' => $conv->control_mode,
            'ai_auto_send_enabled' => (bool) Setting::getVal('flag_ai_auto_send', false),
            'opt_out' => $isOptOut,
        ], 201);
    }

    public function recordInboundMessage(Request $request, int $id): JsonResponse
    {
        $conv = Conversation::query()->find($id);
        if (!$conv) {
            return response()->json(['code' => 'not_found', 'message' => 'Conversation not found.'], 404);
        }

        $data = $request->validate([
            'provider_message_id' => 'nullable|string|max:190',
            'idempotency_key' => 'nullable|string|max:190',
            'message_type' => 'nullable|string|max:40',
            'body' => 'nullable|string|max:8000',
        ]);

        $key = $data['idempotency_key'] ?? $data['provider_message_id'] ?? ('in-' . Str::uuid()->toString());
        $existing = Message::query()->where('idempotency_key', $key)->first();
        if ($existing) {
            return response()->json(['message' => $existing, 'duplicate' => true], 200);
        }

        $msg = DB::transaction(function () use ($conv, $data, $key) {
            $now = now();
            $m = Message::query()->create([
                'conversation_id' => $conv->id,
                'provider_message_id' => $data['provider_message_id'] ?? null,
                'idempotency_key' => $key,
                'direction' => 'inbound',
                'sender_type' => 'customer',
                'message_type' => $data['message_type'] ?? 'text',
                'body' => $data['body'] ?? '',
                'provider_status' => 'received',
            ]);

            $conv->update([
                'status' => 'waiting_team',
                'last_inbound_at' => $now,
                'last_message_at' => $now,
            ]);

            return $m;
        });

        return response()->json(['message' => $msg, 'duplicate' => false], 201);
    }

    public function queueOutbound(Request $request, int $id, ConversationService $convService): JsonResponse
    {
        $conv = Conversation::query()->find($id);
        if (!$conv) {
            return response()->json(['code' => 'not_found', 'message' => 'Conversation not found.'], 404);
        }

        $data = $request->validate([
            'text' => 'required|string|max:4096',
            'sender_type' => 'nullable|in:agent,ai,system',
            'ai_run_id' => 'nullable|integer|min:1',
            'policy_decision' => 'nullable|string|max:80',
        ]);

        $senderType = $data['sender_type'] ?? 'ai';
        if ($senderType === 'ai' && in_array($conv->control_mode, ['human', 'paused'], true)) {
            return response()->json([
                'code' => 'policy_blocked',
                'message' => 'AI outbound blocked because conversation is in human/paused mode.',
                'retryable' => false,
            ], 409);
        }

        if ($senderType === 'ai') {
            $sensitiveViolation = AiSafetyGuardService::detectSensitiveFinancialOrOtp($data['text']);
            if ($sensitiveViolation !== null) {
                $convService->setControlMode($conv, 'human', null, $sensitiveViolation);
                AuditService::log('system', null, 'ai.outbound_blocked_sensitive', 'conversation', $conv->id, [
                    'reason' => $sensitiveViolation,
                ]);

                return response()->json([
                    'code' => 'sensitive_content_blocked',
                    'message' => 'AI outbound blocked: OTP and bank/card details are strictly prohibited.',
                    'retryable' => false,
                ], 422);
            }

            $medicalViolation = AiSafetyGuardService::detectProhibitedMedicalOrSafetyClaim($data['text']);
            if ($medicalViolation !== null) {
                $convService->setControlMode($conv, 'human', null, $medicalViolation);
                AuditService::log('system', null, 'ai.outbound_blocked_medical', 'conversation', $conv->id, [
                    'reason' => $medicalViolation,
                ]);

                return response()->json([
                    'code' => 'medical_claim_blocked',
                    'message' => 'AI outbound blocked: disease-cure, prescription-stoppage, or pregnancy claims require human handling.',
                    'retryable' => false,
                ], 422);
            }
        }

        if ($conv->channel === 'messenger' && empty($conv->provider_conversation_id)) {
            return response()->json([
                'code' => 'missing_psid',
                'message' => 'Messenger PSID is missing on this conversation.',
                'retryable' => false,
            ], 422);
        }

        if ($conv->channel === 'instagram' && empty($conv->provider_conversation_id)) {
            return response()->json([
                'code' => 'missing_igsid',
                'message' => 'Instagram IGSID is missing on this conversation.',
                'retryable' => false,
            ], 422);
        }

        $msg = $convService->queueOutboundMessage(
            $conv,
            $data['text'],
            $senderType,
            null,
            $data['ai_run_id'] ?? null,
            (string) $request->header('Idempotency-Key', ''),
            (string) ($data['policy_decision'] ?? 'policy_passed')
        );

        return response()->json(['message_id' => $msg->id, 'provider_status' => $msg->provider_status], 201);
    }

    public function takeover(Request $request, int $id, ConversationService $convService): JsonResponse
    {
        $conv = Conversation::query()->find($id);
        if (!$conv) {
            return response()->json(['code' => 'not_found', 'message' => 'Conversation not found.'], 404);
        }

        $reason = (string) $request->input('reason', 'api_takeover');
        $convService->setControlMode($conv, 'human', null, $reason);

        return response()->json(['ok' => true, 'control_mode' => 'human']);
    }

    public function resume(Request $request, int $id, ConversationService $convService): JsonResponse
    {
        $conv = Conversation::query()->find($id);
        if (!$conv) {
            return response()->json(['code' => 'not_found', 'message' => 'Conversation not found.'], 404);
        }

        $mode = (string) $request->input('control_mode', 'ai_draft');
        if (!in_array($mode, ['ai_auto', 'ai_draft'], true)) {
            $mode = 'ai_draft';
        }
        $convService->setControlMode($conv, $mode, null, (string) $request->input('reason', 'api_resume'));

        return response()->json(['ok' => true, 'control_mode' => $mode]);
    }

    public function updateMessageStatus(Request $request, int $id): JsonResponse
    {
        $msg = Message::query()->find($id);
        if (!$msg) {
            return response()->json(['code' => 'not_found', 'message' => 'Message not found.'], 404);
        }

        $data = $request->validate([
            'provider_status' => 'required|in:queued,sent,delivered,read,failed,unknown',
            'provider_message_id' => 'nullable|string|max:190',
            'failure_code' => 'nullable|string|max:100',
        ]);

        $rank = ['unknown' => 0, 'queued' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4, 'failed' => 2];
        $currentRank = $rank[$msg->provider_status ?? 'unknown'] ?? 0;
        $nextStatus = (string) $data['provider_status'];
        $nextRank = $rank[$nextStatus] ?? 0;

        // Prevent stale delayed webhooks from regressing delivered/read messages back to queued/sent/failed.
        if (!($msg->provider_status === 'delivered' && $nextStatus === 'failed')
            && !($msg->provider_status === 'read')
            && ($nextStatus === 'failed' || $nextRank >= $currentRank)) {
            $msg->provider_status = $nextStatus;
        } elseif ($msg->provider_status === 'unknown' || empty($msg->provider_status)) {
            $msg->provider_status = $nextStatus;
        }

        if (!empty($data['provider_message_id'])) {
            $msg->provider_message_id = $data['provider_message_id'];
        }
        if (!empty($data['failure_code'])) {
            $msg->failure_code = $data['failure_code'];
        }
        if ($msg->provider_status === 'sent' && !$msg->sent_at) {
            $msg->sent_at = now();
        }
        $msg->save();

        AuditService::log('webhook', null, 'message.status_updated', 'message', $msg->id, [
            'status' => $msg->provider_status,
        ]);

        return response()->json(['ok' => true]);
    }
}
