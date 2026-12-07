<?php

use App\Http\Controllers\Api\AutomationApiController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LeadAndConversationApiController;
use App\Http\Controllers\Api\WebhookIngressController;
use Illuminate\Support\Facades\Route;

// Public webhook ingress routes (strictly signature/token-verified per channel + throttled).
Route::prefix('v1/events')->middleware('throttle:120,1')->group(function () {
    Route::get('{channel}', [WebhookIngressController::class, 'challenge']);
    Route::post('{channel}', [WebhookIngressController::class, 'ingest']);
});

// Service-authenticated API routes for n8n & internal workers (SHA-256 bearer token + throttled).
Route::prefix('v1')->middleware(['service.token', 'throttle:240,1'])->group(function () {
    Route::get('ops/health', [HealthController::class, 'show']);

    Route::get('internal/events/{id}', [AutomationApiController::class, 'getWebhookEvent'])->whereNumber('id');
    Route::post('internal/events/{id}/ack', [AutomationApiController::class, 'ackWebhookEvent'])->whereNumber('id');

    Route::get('outbox/pending', [AutomationApiController::class, 'claimPendingOutbox']);
    Route::post('outbox/{id}/ack', [AutomationApiController::class, 'ackOutbox'])->whereNumber('id');

    Route::get('leads', [LeadAndConversationApiController::class, 'listLeads']);
    Route::post('leads', [LeadAndConversationApiController::class, 'createLead']);
    Route::get('leads/{id}', [LeadAndConversationApiController::class, 'showLead'])->whereNumber('id');
    Route::patch('leads/{id}', [LeadAndConversationApiController::class, 'updateLead'])->whereNumber('id');
    Route::post('leads/{id}/assign', [LeadAndConversationApiController::class, 'assignLead'])->whereNumber('id');

    Route::post('conversations/resolve-inbound', [LeadAndConversationApiController::class, 'resolveInbound']);
    Route::get('conversations/{id}/messages', [LeadAndConversationApiController::class, 'getMessages'])->whereNumber('id');
    Route::post('conversations/{id}/inbound', [LeadAndConversationApiController::class, 'recordInboundMessage'])->whereNumber('id');
    Route::post('conversations/{id}/outbound', [LeadAndConversationApiController::class, 'queueOutbound'])->whereNumber('id');
    Route::post('conversations/{id}/takeover', [LeadAndConversationApiController::class, 'takeover'])->whereNumber('id');
    Route::post('conversations/{id}/resume', [LeadAndConversationApiController::class, 'resume'])->whereNumber('id');

    Route::post('messages/{id}/status', [LeadAndConversationApiController::class, 'updateMessageStatus'])->whereNumber('id');

    Route::get('consents', [AutomationApiController::class, 'listConsents']);
    Route::post('consents', [AutomationApiController::class, 'storeConsent']);

    Route::get('knowledge-items', [AutomationApiController::class, 'listKnowledgeItems']);
    Route::post('ai-runs', [AutomationApiController::class, 'storeAiRun']);

    Route::get('followup-jobs/due', [AutomationApiController::class, 'getDueFollowups']);
    Route::post('followup-jobs/{id}/ack', [AutomationApiController::class, 'ackFollowupJob'])->whereNumber('id');
    Route::post('followup-jobs/cancel-on-optout', [AutomationApiController::class, 'optOutSuppress']);

    Route::post('woocommerce/order-sync', [AutomationApiController::class, 'syncWooCommerceOrder']);
});
