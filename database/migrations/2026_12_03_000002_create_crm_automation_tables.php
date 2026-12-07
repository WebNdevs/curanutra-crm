<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cn_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('cn_leads')->cascadeOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('assignment_type', ['round_robin', 'manual', 'reassignment', 'system']);
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 190)->nullable();
            $table->longText('eligibility_snapshot_json')->nullable();
            $table->dateTime('created_at');

            $table->index(['lead_id', 'created_at']);
            $table->index(['assigned_user_id', 'created_at']);
        });

        Schema::create('cn_rr_cursors', function (Blueprint $table) {
            $table->string('routing_group', 100)->primary();
            $table->unsignedBigInteger('last_user_id')->default(0);
            $table->dateTime('updated_at');
        });

        Schema::create('cn_agent_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('team_id')->default(1);
            $table->string('routing_group', 100)->default('default');
            $table->boolean('active')->default(true);
            $table->boolean('accepts_new_leads')->default(true);
            $table->unsignedInteger('max_open_leads')->default(50);
            $table->longText('working_hours_json')->nullable();
            $table->longText('product_skills_json')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'routing_group'], 'uq_user_routing');
            $table->index(['routing_group', 'team_id', 'active', 'accepts_new_leads'], 'idx_eligibility');
        });

        Schema::create('cn_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('cn_contacts')->cascadeOnDelete();
            $table->enum('channel', ['whatsapp', 'instagram', 'facebook', 'email', 'sms', 'website', 'other']);
            $table->enum('purpose', ['service', 'marketing', 'follow_up', 'other']);
            $table->enum('status', ['granted', 'withdrawn', 'not_granted', 'unknown'])->default('unknown')->index();
            $table->string('source', 100)->nullable();
            $table->string('wording_version', 100)->nullable();
            $table->longText('evidence_json')->nullable();
            $table->dateTime('captured_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['contact_id', 'channel', 'purpose'], 'idx_contact_channel_purpose');
        });

        Schema::create('cn_followup_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 190);
            $table->boolean('enabled')->default(false);
            $table->string('trigger_type', 80);
            $table->longText('conditions_json');
            $table->unsignedInteger('delay_seconds')->default(0);
            $table->string('channel', 32);
            $table->enum('content_mode', ['approved_template', 'approved_snippet', 'ai_grounded_draft'])->default('approved_template');
            $table->string('content_ref', 190)->nullable();
            $table->unsignedSmallInteger('max_attempts')->default(1);
            $table->longText('quiet_hours_json')->nullable();
            $table->longText('stop_conditions_json');
            $table->unsignedInteger('rule_version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['enabled', 'trigger_type'], 'idx_enabled_trigger');
        });

        Schema::create('cn_followup_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('cn_followup_rules')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('cn_leads')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('cn_conversations')->nullOnDelete();
            $table->enum('status', ['scheduled', 'processing', 'sent', 'skipped', 'cancelled', 'failed', 'dead_letter'])->default('scheduled');
            $table->dateTime('due_at');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->string('idempotency_key', 190)->unique();
            $table->string('last_error_code', 100)->nullable();
            $table->string('locked_by', 64)->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('lease_expires_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at'], 'idx_due_status');
            $table->index(['lead_id', 'status'], 'idx_lead_status');
        });

        Schema::create('cn_knowledge_items', function (Blueprint $table) {
            $table->id();
            $table->string('kb_code', 64);
            $table->foreignId('product_id')->nullable()->constrained('cn_products')->nullOnDelete();
            $table->enum('category', ['faq', 'product', 'shipping', 'refund', 'company', 'policy'])->default('faq')->index();
            $table->enum('language', ['hi', 'en', 'hinglish'])->default('hi');
            $table->text('question');
            $table->longText('approved_answer');
            $table->string('source_reference', 255)->nullable();
            $table->text('retrieval_tags')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->enum('status', ['draft', 'review', 'published', 'retired'])->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['kb_code', 'version'], 'uq_kb_code_version');
            $table->index(['status', 'language', 'product_id'], 'idx_status_lang_prod');
        });

        Schema::create('cn_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('external_event_id', 190);
            $table->string('event_type', 100);
            $table->char('payload_hash', 64);
            $table->longText('payload_redacted')->nullable();
            $table->enum('status', ['received', 'queued', 'processing', 'processed', 'retry', 'dead_letter', 'ignored'])->default('received');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->string('locked_by', 64)->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('lease_expires_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->dateTime('received_at')->index();
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('updated_at');

            $table->unique(['provider', 'external_event_id'], 'uq_provider_event');
            $table->index(['status', 'next_attempt_at'], 'idx_status_next_attempt');
        });

        Schema::create('cn_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 100);
            $table->string('aggregate_type', 50);
            $table->unsignedBigInteger('aggregate_id');
            $table->longText('payload_json');
            $table->enum('status', ['pending', 'processing', 'published', 'retry', 'dead_letter'])->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->string('idempotency_key', 190)->unique();
            $table->string('locked_by', 64)->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('lease_expires_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at'], 'idx_status_next');
        });

        Schema::create('cn_audit_log', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 30);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 100);
            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->longText('metadata_redacted_json')->nullable();
            $table->dateTime('created_at');

            $table->index(['entity_type', 'entity_id', 'created_at'], 'idx_entity');
            $table->index(['actor_type', 'actor_id', 'created_at'], 'idx_actor');
            $table->index(['action', 'created_at'], 'idx_action_created');
        });

        Schema::create('cn_ai_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('cn_conversations')->cascadeOnDelete();
            $table->foreignId('inbound_message_id')->constrained('cn_messages')->cascadeOnDelete();
            $table->string('model', 100);
            $table->string('prompt_version', 50);
            $table->string('knowledge_version', 50)->nullable();
            $table->string('intent', 100)->nullable();
            $table->string('detected_language', 20)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->enum('decision', ['auto_send', 'draft', 'handover', 'blocked', 'fallback']);
            $table->longText('safety_flags_json')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->dateTime('created_at');

            $table->index(['conversation_id', 'created_at'], 'idx_ai_conv');
            $table->index(['decision', 'created_at'], 'idx_ai_decision');
        });

        // Service tokens for n8n & WordPress Bridge (hashed SHA-256, never stored plaintext).
        Schema::create('cn_service_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->enum('service_type', ['n8n', 'wordpress_bridge', 'internal']);
            $table->char('token_hash', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });

        // Non-secret channel IDs & runtime safety feature flags.
        Schema::create('cn_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cn_settings');
        Schema::dropIfExists('cn_service_tokens');
        Schema::dropIfExists('cn_ai_runs');
        Schema::dropIfExists('cn_audit_log');
        Schema::dropIfExists('cn_outbox');
        Schema::dropIfExists('cn_webhook_events');
        Schema::dropIfExists('cn_knowledge_items');
        Schema::dropIfExists('cn_followup_jobs');
        Schema::dropIfExists('cn_followup_rules');
        Schema::dropIfExists('cn_consents');
        Schema::dropIfExists('cn_agent_profiles');
        Schema::dropIfExists('cn_rr_cursors');
        Schema::dropIfExists('cn_assignments');
    }
};
