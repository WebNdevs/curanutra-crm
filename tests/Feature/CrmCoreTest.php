<?php

namespace Tests\Feature;

use App\Models\AgentProfile;
use App\Models\Consent;
use App\Models\Conversation;
use App\Models\FollowupJob;
use App\Models\FollowupRule;
use App\Models\Lead;
use App\Models\Outbox;
use App\Models\ServiceToken;
use App\Models\Setting;
use App\Models\User;
use App\Services\FollowupService;
use App\Services\OutboxDispatcherService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CrmCoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_are_blocked(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/api/v1/ops/health')->assertStatus(401);
        $this->getJson('/api/v1/leads')->assertStatus(401);
        $this->postJson('/api/v1/events/whatsapp', ['test' => true])->assertStatus(401);
    }

    public function test_rbac_security_headers_csv_export_and_password_change(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin User',
            'email' => 'admin@curanutra.in',
            'role' => 'admin',
            'team_id' => 1,
            'is_active' => true,
            'password' => Hash::make('VeryStrongPass#2026'),
        ]);

        $agent = User::query()->create([
            'name' => 'Agent One',
            'email' => 'agent@curanutra.in',
            'role' => 'agent',
            'team_id' => 1,
            'is_active' => true,
            'password' => Hash::make('VeryStrongPass#2026'),
        ]);

        $resp = $this->actingAs($agent)->get('/');
        $resp->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->actingAs($agent)->get('/settings')->assertStatus(403);
        $this->actingAs($agent)->get('/team')->assertStatus(403);
        $this->actingAs($agent)->get('/leads/export')->assertStatus(403);

        $this->actingAs($admin)->get('/settings')->assertStatus(200);
        $this->actingAs($admin)->get('/team')->assertStatus(200);
        $this->actingAs($admin)->get('/rules')->assertStatus(200);
        $this->actingAs($admin)->get('/knowledge')->assertStatus(200);
        $this->actingAs($admin)->get('/conversations')->assertStatus(200);
        $this->actingAs($admin)->get('/operations')->assertStatus(200);
        $this->actingAs($admin)->get('/profile')->assertStatus(200);

        // Password change requires valid current password
        $this->actingAs($agent)->post('/profile/password', [
            'current_password' => 'WrongPassword123',
            'password' => 'NewVeryStrong#2026',
            'password_confirmation' => 'NewVeryStrong#2026',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($agent)->post('/profile/password', [
            'current_password' => 'VeryStrongPass#2026',
            'password' => 'NewVeryStrong#2026',
            'password_confirmation' => 'NewVeryStrong#2026',
        ])->assertSessionHas('success');

        $this->assertTrue(Hash::check('NewVeryStrong#2026', $agent->fresh()->password));

        // Create formula-like name to verify CSV formula injection neutralization
        $this->actingAs($admin)->post('/leads', [
            'name' => '=HYPERLINK("http://evil")',
            'phone' => '9876543211',
            'source_channel' => 'manual',
        ]);

        $csvResponse = $this->actingAs($admin)->get('/leads/export');
        $csvResponse->assertStatus(200);
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csvContent);
    }

    public function test_webhook_hmac_verification_and_deduplication(): void
    {
        config(['services.meta.app_secret' => 'test_meta_secret_xyz', 'services.meta.verify_token' => 'verify_me_123']);

        $this->get('/api/v1/events/whatsapp?hub_mode=subscribe&hub_verify_token=verify_me_123&hub_challenge=challenge_ok')
            ->assertStatus(200)
            ->assertSeeText('challenge_ok');

        $payload = json_encode(['id' => 'evt_wa_999', 'event_type' => 'message.received']);
        $sig = 'sha256=' . hash_hmac('sha256', $payload, 'test_meta_secret_xyz');

        $this->call('POST', '/api/v1/events/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=badhash',
        ], $payload)->assertStatus(401);

        $this->call('POST', '/api/v1/events/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $payload)->assertStatus(202)->assertJsonPath('duplicate', false);

        // Replay returns 200 duplicate=true
        $this->call('POST', '/api/v1/events/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $payload)->assertStatus(200)->assertJsonPath('duplicate', true);
    }

    public function test_api_round_robin_followups_woocommerce_sync_and_outbox_dispatcher(): void
    {
        Setting::setVal('flag_followups_enabled', true);
        Setting::setVal('n8n_webhook_base_url', 'http://127.0.0.1:5678');

        $agent = User::query()->create([
            'name' => 'Agent RR',
            'email' => 'rr@curanutra.in',
            'role' => 'agent',
            'team_id' => 1,
            'is_active' => true,
            'password' => Hash::make('VeryStrongPass#2026'),
        ]);

        AgentProfile::query()->create([
            'user_id' => $agent->id,
            'team_id' => 1,
            'routing_group' => 'default',
            'active' => true,
            'accepts_new_leads' => true,
            'max_open_leads' => 50,
        ]);

        $rule = FollowupRule::query()->create([
            'name' => 'Immediate Welcome',
            'enabled' => true,
            'trigger_type' => 'lead_created',
            'conditions_json' => json_encode([]),
            'delay_seconds' => 0,
            'channel' => 'whatsapp',
            'content_mode' => 'approved_template',
            'content_ref' => 'welcome_v1',
            'max_attempts' => 1,
            'quiet_hours_json' => json_encode([]),
            'stop_conditions_json' => json_encode(['customer_replied', 'opt_out', 'converted']),
            'rule_version' => 1,
        ]);

        $plainToken = 'cn_test_service_token_1234567890';
        ServiceToken::query()->create([
            'name' => 'n8n-test',
            'service_type' => 'n8n',
            'token_hash' => hash('sha256', $plainToken),
            'is_active' => true,
        ]);
        $headers = ['Authorization' => 'Bearer ' . $plainToken];

        $createRes = $this->withHeaders($headers)->postJson('/api/v1/leads', [
            'source_channel' => 'whatsapp',
            'source_external_id' => 'wa_lead_001',
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'ramesh@example.com',
        ]);
        $createRes->assertStatus(201);
        $leadId = $createRes->json('lead_id');
        $lead = Lead::query()->findOrFail($leadId);

        // Follow-up job scheduled on lead creation, but skipped if consent missing
        $this->assertEquals(1, FollowupJob::query()->where('lead_id', $leadId)->count());
        $this->withHeaders($headers)->getJson('/api/v1/followup-jobs/due')->assertJsonCount(0, 'items');
        $this->assertEquals('skipped', FollowupJob::query()->where('lead_id', $leadId)->first()->status);

        // Create second lead with granted consent and convert via WooCommerce order sync
        $create2 = $this->withHeaders($headers)->postJson('/api/v1/leads', [
            'source_channel' => 'whatsapp',
            'source_external_id' => 'wa_lead_002',
            'name' => 'Suresh Verma',
            'phone' => '9876543219',
        ])->assertStatus(201);
        $lead2 = Lead::query()->findOrFail($create2->json('lead_id'));
        Consent::query()->create([
            'contact_id' => $lead2->contact_id,
            'channel' => 'whatsapp',
            'purpose' => 'follow_up',
            'status' => 'granted',
            'captured_at' => now(),
        ]);

        $this->withHeaders($headers)->postJson('/api/v1/woocommerce/order-sync', [
            'order_id' => 5501,
            'phone' => '9876543219',
            'order_status' => 'processing',
        ])->assertStatus(200)->assertJsonPath('matched', true);

        $this->assertEquals('converted', $lead2->fresh()->status);
        $this->assertEquals('cancelled', FollowupJob::query()->where('lead_id', $lead2->id)->first()->status);

        // Quiet hours helper checks overnight window (23:30 IST -> 09:05 next morning IST)
        $fuService = new FollowupService();
        $istNightUtc = Carbon::create(2026, 12, 3, 23, 30, 0, 'Asia/Kolkata')->setTimezone('UTC');
        $nextAllowed = $fuService->nextAllowedTimestampIfQuietHours(
            json_encode(['start' => '21:00', 'end' => '09:00', 'tz' => 'Asia/Kolkata']),
            $istNightUtc
        );
        $this->assertNotNull($nextAllowed);
        $this->assertEquals('2026-12-04 09:05', $nextAllowed->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'));

        // Round Robin & Human Takeover block
        $this->withHeaders($headers)->postJson("/api/v1/leads/{$leadId}/assign", [
            'mode' => 'round_robin',
            'routing_group' => 'default',
        ])->assertStatus(200)->assertJsonPath('assigned_user_id', $agent->id);

        $conv = Conversation::query()->create([
            'contact_id' => $lead->contact_id,
            'lead_id' => $leadId,
            'channel' => 'whatsapp',
            'status' => 'open',
            'control_mode' => 'ai_auto',
        ]);

        $this->withHeaders($headers)->postJson("/api/v1/conversations/{$conv->id}/takeover", [
            'reason' => 'medical_question',
        ])->assertStatus(200);

        $this->withHeaders($headers)->postJson("/api/v1/conversations/{$conv->id}/outbound", [
            'text' => 'AI attempt',
            'sender_type' => 'ai',
        ])->assertStatus(409);

        // Outbox dispatcher pushes pending item cleanly via Http::fake()
        Outbox::query()->create([
            'event_type' => 'message.outbound.queued',
            'aggregate_type' => 'message',
            'aggregate_id' => 1,
            'payload_json' => json_encode(['hello' => 'world']),
            'status' => 'pending',
            'idempotency_key' => 'test-outbox-dispatch-1',
        ]);

        Http::fake(['http://127.0.0.1:5678/*' => Http::response(['ok' => true], 200)]);
        $dispatchRes = (new OutboxDispatcherService())->dispatchPending(10);
        $this->assertEquals(1, $dispatchRes['dispatched']);
        $this->assertEquals('published', Outbox::query()->where('idempotency_key', 'test-outbox-dispatch-1')->first()->status);

        // One-shot resolve-inbound creates lead/conv/message and handles STOP opt-out
        $inRes = $this->withHeaders($headers)->postJson('/api/v1/conversations/resolve-inbound', [
            'channel' => 'whatsapp',
            'external_user_id' => '919811112222',
            'provider_message_id' => 'wamid.test.1',
            'name' => 'Inbound Customer',
            'text' => 'Vikalp price kya hai?',
        ]);
        $inRes->assertStatus(201)->assertJsonPath('duplicate', false)->assertJsonPath('opt_out', false);

        // Duplicate wamid returns 200 duplicate=true
        $this->withHeaders($headers)->postJson('/api/v1/conversations/resolve-inbound', [
            'channel' => 'whatsapp',
            'external_user_id' => '919811112222',
            'provider_message_id' => 'wamid.test.1',
            'text' => 'Vikalp price kya hai?',
        ])->assertStatus(200)->assertJsonPath('duplicate', true);

        // STOP keyword automatically pauses conversation and records opt-out
        $this->withHeaders($headers)->postJson('/api/v1/conversations/resolve-inbound', [
            'channel' => 'whatsapp',
            'external_user_id' => '919811112222',
            'provider_message_id' => 'wamid.test.2',
            'text' => 'STOP',
        ])->assertStatus(201)->assertJsonPath('opt_out', true)->assertJsonPath('control_mode', 'paused');
    }

    public function test_website_conversation_email_reply_and_optional_whatsapp_queue(): void
    {
        Mail::fake();

        $admin = User::query()->create([
            'name' => 'Admin Mailer',
            'email' => 'admin-mail@curanutra.in',
            'role' => 'admin',
            'team_id' => 1,
            'is_active' => true,
            'password' => Hash::make('VeryStrongPass#2026'),
        ]);

        $leadService = new \App\Services\LeadService();
        $res = $leadService->createLead([
            'source_channel' => 'website',
            'source_external_id' => 'cf7_web_101',
            'name' => 'Ananya Sharma',
            'phone' => '9876501234',
            'email' => 'ananya@example.com',
            'initial_note' => 'Need details about Vikalp capsules',
        ]);

        $conv = (new \App\Services\ConversationService())->getOrCreateForLead($res['lead'], 'website');

        // Default website reply sends Email immediately
        $this->actingAs($admin)->post("/conversations/{$conv->id}/reply", [
            'delivery_channel' => 'email',
            'email_subject' => 'CuraNutra Vikalp Details',
            'reply_text' => 'Namaste Ananya, please find Vikalp details attached.',
        ])->assertRedirect(route('crm.conversations.index', ['conv_id' => $conv->id]))
            ->assertSessionHas('success');

        $sentEmailMsg = $conv->messages()->where('message_type', 'email')->first();
        $this->assertNotNull($sentEmailMsg);
        $this->assertEquals('sent', $sentEmailMsg->provider_status);

        // Optional WhatsApp reply on same website conversation queues Outbox with whatsapp channel
        $this->actingAs($admin)->post("/conversations/{$conv->id}/reply", [
            'delivery_channel' => 'whatsapp',
            'reply_text' => 'Hi Ananya, dropping a quick WhatsApp follow-up.',
        ])->assertRedirect(route('crm.conversations.index', ['conv_id' => $conv->id]))
            ->assertSessionHas('success');

        $waOutbox = Outbox::query()->latest('id')->first();
        $this->assertNotNull($waOutbox);
        $payload = json_decode((string) $waOutbox->payload_json, true);
        $this->assertEquals('whatsapp', $payload['channel']);
        $this->assertEquals('website', $payload['conversation_channel']);

        // Missing email returns clean error without creating sent message
        $noEmailLead = $leadService->createLead([
            'source_channel' => 'website',
            'source_external_id' => 'cf7_web_102',
            'name' => 'Phone Only User',
            'phone' => '9876509999',
        ]);
        $noEmailConv = (new \App\Services\ConversationService())->getOrCreateForLead($noEmailLead['lead'], 'website');

        $this->actingAs($admin)->post("/conversations/{$noEmailConv->id}/reply", [
            'delivery_channel' => 'email',
            'reply_text' => 'Hello',
        ])->assertSessionHas('error');

        $this->assertEquals(0, $noEmailConv->messages()->count());
    }
}
