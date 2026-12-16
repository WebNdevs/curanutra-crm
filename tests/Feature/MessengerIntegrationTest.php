<?php

namespace Tests\Feature;

use App\Models\ChannelIdentity;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Outbox;
use App\Models\ServiceToken;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\OutboxDispatcherService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessengerIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_messenger_webhook_get_verification_and_hmac_validation_and_dedup(): void
    {
        config([
            'services.meta.app_secret' => 'meta_messenger_secret_123',
            'services.meta.verify_token' => 'messenger_verify_token_abc',
        ]);

        // Missing / wrong verify token fails closed
        $this->get('/api/v1/events/messenger?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')
            ->assertStatus(403);

        // Wrong mode fails closed
        $this->get('/api/v1/events/messenger?hub_mode=unsubscribe&hub_verify_token=messenger_verify_token_abc&hub_challenge=12345')
            ->assertStatus(403);

        // Valid verification returns challenge as plain text
        $this->get('/api/v1/events/messenger?hub_mode=subscribe&hub_verify_token=messenger_verify_token_abc&hub_challenge=fb_challenge_999')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSeeText('fb_challenge_999');

        $messengerPayload = json_encode([
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300400',
                    'time' => 1765350000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'psid_99887766'],
                            'recipient' => ['id' => '100200300400'],
                            'timestamp' => 1765350000000,
                            'message' => [
                                'mid' => 'm_messenger_001',
                                'text' => 'Hi, want details for Vikalp',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        // Missing or invalid signature fails with 401
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $messengerPayload)->assertStatus(401);

        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
        ], $messengerPayload)->assertStatus(401);

        // Rejects non-page objects (e.g. WhatsApp payload mistakenly routed to Messenger endpoint)
        $waObjectPayload = json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);
        $waSig = 'sha256=' . hash_hmac('sha256', $waObjectPayload, 'meta_messenger_secret_123');
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $waSig,
        ], $waObjectPayload)->assertStatus(422)->assertJsonPath('code', 'channel_mismatch');

        // Valid signed Messenger payload creates webhook event + messenger.webhook.received outbox item
        $sig = 'sha256=' . hash_hmac('sha256', $messengerPayload, 'meta_messenger_secret_123');
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $messengerPayload)->assertStatus(202)->assertJsonPath('duplicate', false);

        $event = WebhookEvent::query()->where('provider', 'messenger')->first();
        $this->assertNotNull($event);
        $this->assertEquals('m_messenger_001', $event->external_event_id);
        $this->assertEquals('messenger.message', $event->event_type);

        $outbox = Outbox::query()->where('aggregate_id', $event->id)->first();
        $this->assertNotNull($outbox);
        $this->assertEquals('messenger.webhook.received', $outbox->event_type);

        // Duplicate delivery is deduplicated cleanly
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $messengerPayload)->assertStatus(200)->assertJsonPath('duplicate', true);
        $this->assertEquals(1, WebhookEvent::query()->where('provider', 'messenger')->count());

        // Postback event is accepted and deduplicated
        $postbackPayload = json_encode([
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300400',
                    'time' => 1765350005000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'psid_99887766'],
                            'recipient' => ['id' => '100200300400'],
                            'timestamp' => 1765350005000,
                            'postback' => [
                                'title' => 'Get Started',
                                'payload' => 'GET_STARTED',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $pbSig = 'sha256=' . hash_hmac('sha256', $postbackPayload, 'meta_messenger_secret_123');
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $pbSig,
        ], $postbackPayload)->assertStatus(202)->assertJsonPath('duplicate', false);

        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $pbSig,
        ], $postbackPayload)->assertStatus(200)->assertJsonPath('duplicate', true);
    }

    public function test_messenger_inbound_psid_postback_and_outbound_channel_isolation(): void
    {
        Setting::setVal('n8n_webhook_base_url', 'http://127.0.0.1:5678');
        Setting::setVal('facebook_page_id', '100200300400');

        $admin = User::query()->create([
            'name' => 'Admin User',
            'email' => 'admin-msgr@curanutra.in',
            'role' => 'admin',
            'team_id' => 1,
            'is_active' => true,
            'password' => Hash::make('VeryStrongPass#2026'),
        ]);

        $plainToken = 'cn_messenger_test_token_12345';
        ServiceToken::query()->create([
            'name' => 'n8n-messenger-test',
            'service_type' => 'n8n',
            'token_hash' => hash('sha256', $plainToken),
            'is_active' => true,
        ]);
        $headers = ['Authorization' => 'Bearer ' . $plainToken];

        // 1. PSID-only inbound text message (no phone/email/name) creates Contact, ChannelIdentity, Lead, Conversation
        $inRes = $this->withHeaders($headers)->postJson('/api/v1/conversations/resolve-inbound', [
            'channel' => 'messenger',
            'external_user_id' => 'psid_7766554433',
            'provider_account_id' => '100200300400',
            'provider_message_id' => 'm_fb_text_1',
            'message_type' => 'text',
            'text' => 'Namaste, price bataiye',
        ])->assertStatus(201)->assertJsonPath('duplicate', false);

        $convId = $inRes->json('conversation_id');
        $leadId = $inRes->json('lead_id');
        $contactId = $inRes->json('contact_id');

        $conv = Conversation::query()->findOrFail($convId);
        $lead = Lead::query()->findOrFail($leadId);
        $this->assertEquals('messenger', $conv->channel);
        $this->assertEquals('psid_7766554433', $conv->provider_conversation_id);
        $this->assertEquals('messenger', $lead->source_channel);
        $this->assertEquals('100200300400', $lead->page_id);

        $identity = ChannelIdentity::query()
            ->where('channel', 'messenger')
            ->where('external_user_id', 'psid_7766554433')
            ->first();
        $this->assertNotNull($identity);
        $this->assertEquals($contactId, $identity->contact_id);
        $this->assertEquals('100200300400', $identity->provider_account_id);

        // 2. Postback from same PSID reuses same lead & conversation
        $pbRes = $this->withHeaders($headers)->postJson('/api/v1/conversations/resolve-inbound', [
            'channel' => 'messenger',
            'external_user_id' => 'psid_7766554433',
            'provider_account_id' => '100200300400',
            'provider_message_id' => 'pb_fb_1',
            'message_type' => 'postback',
            'text' => 'Get Started (GET_STARTED)',
        ])->assertStatus(201)->assertJsonPath('duplicate', false);

        $this->assertEquals($convId, $pbRes->json('conversation_id'));
        $this->assertEquals($leadId, $pbRes->json('lead_id'));

        // 3. WhatsApp inbound stays completely isolated from Messenger thread
        $waRes = $this->withHeaders($headers)->postJson('/api/v1/conversations/resolve-inbound', [
            'channel' => 'whatsapp',
            'external_user_id' => '919876543210',
            'provider_message_id' => 'wamid.isolated.1',
            'name' => 'WA User',
            'text' => 'Hello on WhatsApp',
        ])->assertStatus(201);
        $waConvId = $waRes->json('conversation_id');
        $this->assertNotEquals($convId, $waConvId);

        // 4. Agent reply on Messenger conversation queues messenger.outbound.queued
        $this->actingAs($admin)->post("/conversations/{$convId}/reply", [
            'delivery_channel' => 'messenger',
            'reply_text' => 'Namaste! Vikalp ke baare me jaankari bhej rahe hain.',
        ])->assertRedirect(route('crm.conversations.index', ['conv_id' => $convId]))
            ->assertSessionHas('success');

        // Attempting to send Messenger delivery on a WhatsApp conversation is blocked
        $this->actingAs($admin)->post("/conversations/{$waConvId}/reply", [
            'delivery_channel' => 'messenger',
            'reply_text' => 'Cross-channel attempt',
        ])->assertSessionHas('error');

        // Agent reply on WhatsApp conversation queues standard message.outbound.queued
        $this->actingAs($admin)->post("/conversations/{$waConvId}/reply", [
            'delivery_channel' => 'whatsapp',
            'reply_text' => 'WhatsApp reply',
        ])->assertSessionHas('success');

        // 5. WhatsApp outbox poll (default without channel=messenger) NEVER claims Messenger items
        $waPoll = $this->withHeaders($headers)->getJson('/api/v1/outbox/pending?limit=10&worker=n8n');
        $waPoll->assertStatus(200)->assertJsonCount(1, 'items');
        $this->assertEquals('message.outbound.queued', $waPoll->json('items.0.event_type'));

        // Re-reset WA item back to pending for dispatcher test, then test Messenger-only poll
        Outbox::query()->where('event_type', 'message.outbound.queued')->update([
            'status' => 'pending',
            'locked_by' => null,
            'locked_at' => null,
            'lease_expires_at' => null,
        ]);

        $msgrPoll = $this->withHeaders($headers)->getJson('/api/v1/outbox/pending?limit=10&worker=n8n-messenger&channel=messenger');
        $msgrPoll->assertStatus(200)->assertJsonCount(1, 'items');
        $this->assertEquals('messenger.outbound.queued', $msgrPoll->json('items.0.event_type'));

        // Reset Messenger item to pending and verify OutboxDispatcherService routes each channel separately
        Outbox::query()->where('event_type', 'messenger.outbound.queued')->update([
            'status' => 'pending',
            'locked_by' => null,
            'locked_at' => null,
            'lease_expires_at' => null,
        ]);

        Http::fake(['http://127.0.0.1:5678/*' => Http::response(['ok' => true], 200)]);
        $dispatchRes = (new OutboxDispatcherService())->dispatchPending(20);
        $this->assertEquals(2, $dispatchRes['dispatched']);

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'http://127.0.0.1:5678/webhook/curanutra-messenger'
                && ($req->data()['event_type'] ?? null) === 'messenger.outbound.queued';
        });

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'http://127.0.0.1:5678/webhook/curanutra-crm-outbox'
                && ($req->data()['event_type'] ?? null) === 'message.outbound.queued';
        });

        // 6. Missing PSID on a Messenger conversation rejects API outbound cleanly
        $noPsidConv = Conversation::query()->create([
            'contact_id' => $lead->contact_id,
            'lead_id' => $lead->id,
            'channel' => 'messenger',
            'provider_conversation_id' => null,
            'status' => 'open',
            'control_mode' => 'ai_auto',
        ]);

        $this->withHeaders($headers)->postJson("/api/v1/conversations/{$noPsidConv->id}/outbound", [
            'text' => 'Should fail without PSID',
            'sender_type' => 'ai',
        ])->assertStatus(422)->assertJsonPath('code', 'missing_psid');

        // 7. CRM Web Inbox, Lead Inbox & Settings render Messenger cleanly (in Asia/Kolkata IST)
        $conv->messages()->where('provider_message_id', 'm_fb_text_1')->update([
            'created_at' => Carbon::create(2026, 12, 15, 5, 24, 0, 'UTC'),
        ]);

        $this->actingAs($admin)->get("/conversations?channel=messenger&conv_id={$convId}")
            ->assertStatus(200)
            ->assertSeeText('Facebook Messenger')
            ->assertSeeText('Queue Messenger Reply')
            ->assertSeeText('2026-12-15 10:54 IST');

        $this->actingAs($admin)->get('/leads?source=messenger')
            ->assertStatus(200)
            ->assertSeeText('messenger');

        $this->actingAs($admin)->get('/settings')
            ->assertStatus(200)
            ->assertSeeText('CN_META_PAGE_ACCESS_TOKEN');
    }

    public function test_page_webhook_routes_leadgen_to_n8n_fb_leadgen_without_mixing_messenger(): void
    {
        config(['services.meta.app_secret' => 'meta_messenger_secret_123']);
        Setting::setVal('n8n_webhook_base_url', 'http://127.0.0.1:5678');

        $plainToken = 'cn_leadgen_test_token_12345';
        ServiceToken::query()->create([
            'name' => 'n8n-leadgen-test',
            'service_type' => 'n8n',
            'token_hash' => hash('sha256', $plainToken),
            'is_active' => true,
        ]);
        $headers = ['Authorization' => 'Bearer ' . $plainToken];

        $leadgenPayload = json_encode([
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300400',
                    'time' => 1765700000,
                    'changes' => [
                        [
                            'field' => 'leadgen',
                            'value' => [
                                'leadgen_id' => '999888777666',
                                'page_id' => '100200300400',
                                'form_id' => '555444333222',
                                'ad_id' => '111222333444',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $sig = 'sha256=' . hash_hmac('sha256', $leadgenPayload, 'meta_messenger_secret_123');

        // Meta sends leadgen to the shared Page callback URL (/api/v1/events/messenger)
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $leadgenPayload)->assertStatus(202)->assertJsonPath('duplicate', false);

        // Replay is deduplicated on leadgen_id
        $this->call('POST', '/api/v1/events/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $leadgenPayload)->assertStatus(200)->assertJsonPath('duplicate', true);

        $event = WebhookEvent::query()->where('provider', 'facebook_lead_ads')->first();
        $this->assertNotNull($event);
        $this->assertEquals('leadgen_999888777666', $event->external_event_id);
        $this->assertEquals('facebook_lead_ads.leadgen', $event->event_type);

        $outbox = Outbox::query()->where('aggregate_id', $event->id)->first();
        $this->assertNotNull($outbox);
        $this->assertEquals('facebook_lead_ads.webhook.received', $outbox->event_type);

        // Neither WhatsApp nor Messenger outbox polls steal leadgen items
        $this->withHeaders($headers)->getJson('/api/v1/outbox/pending?limit=10&worker=n8n')
            ->assertStatus(200)->assertJsonCount(0, 'items');
        $this->withHeaders($headers)->getJson('/api/v1/outbox/pending?limit=10&worker=n8n-messenger&channel=messenger')
            ->assertStatus(200)->assertJsonCount(0, 'items');

        // OutboxDispatcherService forwards the exact Meta entry payload to /webhook/curanutra-fb-leadgen
        Http::fake(['http://127.0.0.1:5678/*' => Http::response(['ok' => true], 200)]);
        $dispatchRes = (new OutboxDispatcherService())->dispatchPending(10);
        $this->assertEquals(1, $dispatchRes['dispatched']);

        Http::assertSent(function (HttpClientRequest $req) use ($event) {
            $data = $req->data();
            return $req->url() === 'http://127.0.0.1:5678/webhook/curanutra-fb-leadgen'
                && ($req->header('X-CuraNutra-Webhook-Event-Id')[0] ?? null) === (string) $event->id
                && ($data['entry'][0]['changes'][0]['value']['leadgen_id'] ?? null) === '999888777666';
        });

        // Instagram Lead Ads payload also routes cleanly and accepts page_id on lead creation
        $igLeadgenPayload = json_encode([
            'object' => 'instagram',
            'entry' => [
                [
                    'id' => '178414000000',
                    'time' => 1765700100,
                    'changes' => [
                        [
                            'field' => 'leadgen',
                            'value' => [
                                'leadgen_id' => '888777666555',
                                'page_id' => '100200300400',
                                'form_id' => '555444333222',
                                'ad_id' => '111222333444',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $igSig = 'sha256=' . hash_hmac('sha256', $igLeadgenPayload, 'meta_messenger_secret_123');
        $this->call('POST', '/api/v1/events/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $igSig,
        ], $igLeadgenPayload)->assertStatus(202)->assertJsonPath('duplicate', false);

        $this->withHeaders($headers)->postJson('/api/v1/leads', [
            'source_channel' => 'instagram',
            'source_external_id' => '888777666555',
            'page_id' => '100200300400',
            'name' => 'IG Lead',
            'phone' => '9876543211',
        ])->assertStatus(201);
        $this->assertEquals('100200300400', Lead::query()->where('source_external_id', '888777666555')->first()?->page_id);

        $this->assertEquals('published', $outbox->fresh()->status);
        $this->assertEquals('processed', $event->fresh()->status);

        $admin = User::query()->create([
            'name' => 'Ops Admin',
            'email' => 'ops-admin@curanutra.in',
            'role' => 'admin',
            'team_id' => 1,
            'is_active' => true,
            'password' => Hash::make('VeryStrongPass#2026'),
        ]);

        $this->actingAs($admin)->get("/operations?tab=webhooks&event_id={$event->id}")
            ->assertStatus(200)
            ->assertSeeText("Webhook Event #{$event->id} — Full Details")
            ->assertSeeText('999888777666');

        $this->actingAs($admin)->get("/operations?tab=outbox&outbox_id={$outbox->id}")
            ->assertStatus(200)
            ->assertSeeText("Outbox Item #{$outbox->id} — Full Details")
            ->assertSeeText('facebook_lead_ads.webhook.received');
    }
}
