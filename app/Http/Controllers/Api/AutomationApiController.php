<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Models\Consent;
use App\Models\Contact;
use App\Models\FollowupJob;
use App\Models\KnowledgeItem;
use App\Models\Lead;
use App\Models\Outbox;
use App\Models\WebhookEvent;
use App\Services\AuditService;
use App\Services\FollowupService;
use App\Services\LeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AutomationApiController extends Controller
{
    public function getWebhookEvent(int $id): JsonResponse
    {
        $event = WebhookEvent::query()->find($id);
        if (!$event) {
            return response()->json(['code' => 'not_found', 'message' => 'Event not found.'], 404);
        }
        return response()->json($event);
    }

    public function ackWebhookEvent(Request $request, int $id): JsonResponse
    {
        $event = WebhookEvent::query()->find($id);
        if (!$event) {
            return response()->json(['code' => 'not_found', 'message' => 'Event not found.'], 404);
        }

        $data = $request->validate([
            'status' => 'required|in:processed,retry,dead_letter,ignored',
            'last_error_code' => 'nullable|string|max:100',
        ]);

        $event->status = $data['status'];
        $event->last_error_code = $data['last_error_code'] ?? null;
        if ($data['status'] === 'processed') {
            $event->processed_at = now();
        } elseif ($data['status'] === 'retry') {
            $event->attempts += 1;
            $event->next_attempt_at = now()->addMinutes(min(60, 5 * $event->attempts));
        }
        $event->locked_by = null;
        $event->locked_at = null;
        $event->lease_expires_at = null;
        $event->save();

        return response()->json(['ok' => true]);
    }

    public function claimPendingOutbox(Request $request): JsonResponse
    {
        $limit = min(50, max(1, (int) $request->query('limit', 10)));
        $worker = substr((string) $request->query('worker', 'n8n-default'), 0, 64);
        $channel = (string) $request->query('channel', '');
        $now = now();

        // Release stale processing leases first so crashed workers never stall deliveries.
        Outbox::query()
            ->where('status', 'processing')
            ->whereNotNull('lease_expires_at')
            ->where('lease_expires_at', '<', $now)
            ->update([
                'status' => 'retry',
                'locked_by' => null,
                'locked_at' => null,
                'lease_expires_at' => null,
            ]);

        $rows = DB::transaction(function () use ($limit, $worker, $channel, $now) {
            $query = Outbox::query()
                ->whereIn('status', ['pending', 'retry'])
                ->where(function ($q) use ($now) {
                    $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
                });

            // Isolate Messenger, Instagram DM, and Leadgen outbox items from the existing WhatsApp polling workflow.
            if ($channel === 'messenger') {
                $query->where('event_type', 'like', 'messenger.%');
            } elseif ($channel === 'instagram') {
                $query->where('event_type', 'like', 'instagram.%');
            } elseif ($channel === 'facebook_lead_ads') {
                $query->where('event_type', 'like', 'facebook_lead_ads.%');
            } elseif ($channel !== 'all') {
                $query->where('event_type', 'not like', 'messenger.%')
                    ->where('event_type', 'not like', 'instagram.%')
                    ->where('event_type', 'not like', 'facebook_lead_ads.%');
            }

            $claimed = $query
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            foreach ($claimed as $row) {
                $row->update([
                    'status' => 'processing',
                    'locked_by' => $worker,
                    'locked_at' => $now,
                    'lease_expires_at' => $now->copy()->addMinutes(5),
                ]);
            }

            return $claimed;
        });

        return response()->json(['items' => $rows]);
    }

    public function ackOutbox(Request $request, int $id): JsonResponse
    {
        $row = Outbox::query()->find($id);
        if (!$row) {
            return response()->json(['code' => 'not_found', 'message' => 'Outbox item not found.'], 404);
        }

        $data = $request->validate([
            'status' => 'required|in:published,retry,dead_letter',
            'last_error_code' => 'nullable|string|max:100',
        ]);

        $row->status = $data['status'];
        $row->last_error_code = $data['last_error_code'] ?? null;
        if ($data['status'] === 'retry') {
            $row->attempts += 1;
            if ($row->attempts >= 5) {
                $row->status = 'dead_letter';
                $row->next_attempt_at = null;
            } else {
                $row->next_attempt_at = now()->addMinutes(min(60, 5 * $row->attempts));
            }
        }
        $row->locked_by = null;
        $row->locked_at = null;
        $row->lease_expires_at = null;
        $row->save();

        return response()->json(['ok' => true]);
    }

    public function listConsents(Request $request): JsonResponse
    {
        $contactId = (int) $request->query('contact_id', 0);
        if ($contactId <= 0) {
            return response()->json(['code' => 'invalid_request', 'message' => 'contact_id is required.'], 400);
        }

        return response()->json([
            'items' => Consent::query()->where('contact_id', $contactId)->latest('id')->get(),
        ]);
    }

    public function storeConsent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'contact_id' => 'required|integer|exists:cn_contacts,id',
            'channel' => 'required|in:whatsapp,instagram,facebook,messenger,email,sms,website,other',
            'purpose' => 'required|in:service,marketing,follow_up,other',
            'status' => 'required|in:granted,withdrawn,not_granted,unknown',
            'source' => 'nullable|string|max:100',
            'wording_version' => 'nullable|string|max:100',
        ]);

        $consent = Consent::query()->create([
            'contact_id' => $data['contact_id'],
            'channel' => $data['channel'],
            'purpose' => $data['purpose'],
            'status' => $data['status'],
            'source' => $data['source'] ?? 'api',
            'wording_version' => $data['wording_version'] ?? 'v1.0',
            'captured_at' => $data['status'] === 'granted' ? now() : null,
            'withdrawn_at' => $data['status'] === 'withdrawn' ? now() : null,
        ]);

        AuditService::log('system', null, 'consent.recorded', 'contact', (int) $data['contact_id'], [
            'channel' => $data['channel'],
            'purpose' => $data['purpose'],
            'status' => $data['status'],
        ]);

        return response()->json($consent, 201);
    }

    public function listKnowledgeItems(Request $request): JsonResponse
    {
        $lang = (string) $request->query('language', '');
        $productId = (string) $request->query('product_id', '');
        $ver = (int) Cache::get('cn_kb_cache_ver', 1);
        $cacheKey = 'cn_kb_items_v' . $ver . '_' . md5($lang . '|' . $productId);

        $items = Cache::remember($cacheKey, 60, function () use ($lang, $productId) {
            $query = KnowledgeItem::query()
                ->where('status', 'published')
                ->where(function ($q) {
                    $q->whereNull('effective_from')->orWhere('effective_from', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', now());
                });

            if ($lang !== '') {
                $query->where('language', $lang);
            }
            if ($productId !== '') {
                $query->where('product_id', (int) $productId);
            }

            return $query->latest('id')->limit(100)->get();
        });

        return response()->json(['items' => $items]);
    }

    public function storeAiRun(Request $request): JsonResponse
    {
        $data = $request->validate([
            'conversation_id' => 'required|integer|exists:cn_conversations,id',
            'inbound_message_id' => 'required|integer|exists:cn_messages,id',
            'model' => 'required|string|max:100',
            'prompt_version' => 'required|string|max:50',
            'knowledge_version' => 'nullable|string|max:50',
            'intent' => 'nullable|string|max:100',
            'detected_language' => 'nullable|string|max:20',
            'confidence' => 'nullable|numeric|min:0|max:1',
            'decision' => 'required|in:auto_send,draft,handover,blocked,fallback',
            'safety_flags' => 'nullable|array',
            'latency_ms' => 'nullable|integer|min:0',
            'input_tokens' => 'nullable|integer|min:0',
            'output_tokens' => 'nullable|integer|min:0',
        ]);

        $run = AiRun::query()->create([
            'conversation_id' => $data['conversation_id'],
            'inbound_message_id' => $data['inbound_message_id'],
            'model' => $data['model'],
            'prompt_version' => $data['prompt_version'],
            'knowledge_version' => $data['knowledge_version'] ?? null,
            'intent' => $data['intent'] ?? null,
            'detected_language' => $data['detected_language'] ?? null,
            'confidence' => $data['confidence'] ?? null,
            'decision' => $data['decision'],
            'safety_flags_json' => !empty($data['safety_flags']) ? json_encode($data['safety_flags']) : null,
            'latency_ms' => $data['latency_ms'] ?? null,
            'input_tokens' => $data['input_tokens'] ?? null,
            'output_tokens' => $data['output_tokens'] ?? null,
            'created_at' => now(),
        ]);

        return response()->json(['ai_run_id' => $run->id], 201);
    }

    public function getDueFollowups(Request $request, FollowupService $followupService): JsonResponse
    {
        $limit = min(50, max(1, (int) $request->query('limit', 20)));
        $worker = substr((string) $request->query('worker', 'n8n-scheduler'), 0, 64);

        return response()->json([
            'items' => $followupService->claimDueJobs($limit, $worker),
        ]);
    }

    public function ackFollowupJob(Request $request, int $id): JsonResponse
    {
        $job = FollowupJob::query()->find($id);
        if (!$job) {
            return response()->json(['code' => 'not_found', 'message' => 'Follow-up job not found.'], 404);
        }

        $data = $request->validate([
            'status' => 'required|in:sent,skipped,cancelled,failed,dead_letter',
            'last_error_code' => 'nullable|string|max:100',
        ]);

        $job->status = $data['status'];
        $job->last_error_code = $data['last_error_code'] ?? null;
        if ($data['status'] === 'sent' || $data['status'] === 'failed') {
            $job->attempt_count += 1;
        }
        $job->locked_by = null;
        $job->locked_at = null;
        $job->lease_expires_at = null;
        $job->save();

        return response()->json(['ok' => true]);
    }

    public function optOutSuppress(Request $request, FollowupService $followupService): JsonResponse
    {
        $data = $request->validate([
            'contact_id' => 'required|integer|exists:cn_contacts,id',
            'channel' => 'required|in:whatsapp,instagram,facebook,messenger,email,sms,website,other',
        ]);

        $cancelled = $followupService->cancelOnOptOut((int) $data['contact_id'], $data['channel']);

        return response()->json(['ok' => true, 'cancelled_jobs' => $cancelled]);
    }

    public function syncWooCommerceOrder(Request $request, FollowupService $followupService): JsonResponse
    {
        $data = $request->validate([
            'order_id' => 'required|integer|min:1',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:32',
            'order_status' => 'nullable|string|max:50',
        ]);

        $phone = LeadService::normalizePhone($data['phone'] ?? null);
        $email = !empty($data['email']) ? strtolower(trim((string) $data['email'])) : null;

        $contact = null;
        if ($phone) {
            $contact = Contact::query()->where('normalized_phone', $phone)->first();
        }
        if (!$contact && $email) {
            $contact = Contact::query()->where('normalized_email', $email)->first();
        }

        if (!$contact) {
            return response()->json(['matched' => false, 'reason' => 'no_matching_contact']);
        }

        $orderStatus = strtolower(trim((string) ($data['order_status'] ?? '')));
        if (in_array($orderStatus, ['cancelled', 'failed', 'refunded', 'trash'], true)) {
            return response()->json([
                'matched' => false,
                'reason' => 'non_convertible_order_status',
            ]);
        }

        $orderId = (int) $data['order_id'];
        $existingLinked = Lead::query()
            ->where('contact_id', $contact->id)
            ->where('converted_order_id', $orderId)
            ->latest('id')
            ->first();

        if ($existingLinked) {
            return response()->json([
                'matched' => true,
                'lead_id' => $existingLinked->id,
                'already_linked' => true,
            ]);
        }

        $lead = Lead::query()
            ->where('contact_id', $contact->id)
            ->whereNotIn('status', ['converted', 'lost', 'archived'])
            ->latest('id')
            ->first();

        if (!$lead) {
            return response()->json(['matched' => false, 'reason' => 'no_active_lead']);
        }

        $lead->update([
            'converted_order_id' => $orderId,
            'status' => 'converted',
            'last_activity_at' => now(),
        ]);
        $followupService->cancelPendingForLead($lead->id, 'order_converted');

        AuditService::log('system', null, 'lead.converted_woocommerce', 'lead', $lead->id, [
            'order_id' => $orderId,
            'order_status' => $data['order_status'] ?? 'unknown',
        ]);

        return response()->json([
            'matched' => true,
            'lead_id' => $lead->id,
            'already_linked' => false,
        ]);
    }
}
