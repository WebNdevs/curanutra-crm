<?php

use App\Http\Controllers\Api\AutomationApiController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LeadAndConversationApiController;
use App\Http\Controllers\Api\WebhookIngressController;
use Illuminate\Support\Facades\Route;

// Public webhook ingress routes (strictly signature/token-verified per channel + high-burst throttled).
Route::prefix('v1/events')->middleware('throttle:webhook-ingress')->group(function () {
    Route::get('{channel}', [WebhookIngressController::class, 'challenge']);
    Route::post('{channel}', [WebhookIngressController::class, 'ingest']);
});

// WordPress / WooCommerce bridge & n8n allowed endpoints (least-privilege token scoping)
Route::prefix('v1')->middleware(['service.token:n8n,internal,wordpress_bridge', 'throttle:service-api'])->group(function () {
    Route::post('leads', [LeadAndConversationApiController::class, 'createLead']);
    Route::post('woocommerce/order-sync', [AutomationApiController::class, 'syncWooCommerceOrder']);
});

// Service-authenticated API routes for n8n & internal workers only (SHA-256 bearer token + burst-safe throttle).
Route::prefix('v1')->middleware(['service.token:n8n,internal', 'throttle:service-api'])->group(function () {
    Route::get('ops/health', [HealthController::class, 'show']);

    Route::get('internal/events/{id}', [AutomationApiController::class, 'getWebhookEvent'])->whereNumber('id');
    Route::post('internal/events/{id}/ack', [AutomationApiController::class, 'ackWebhookEvent'])->whereNumber('id');

    Route::get('outbox/pending', [AutomationApiController::class, 'claimPendingOutbox']);
    Route::post('outbox/{id}/ack', [AutomationApiController::class, 'ackOutbox'])->whereNumber('id');

    Route::get('leads', [LeadAndConversationApiController::class, 'listLeads']);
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
});
