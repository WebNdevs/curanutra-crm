<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cn_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('display_name', 190)->nullable();
            $table->string('normalized_phone', 32)->nullable()->index();
            $table->string('normalized_email', 190)->nullable()->index();
            $table->enum('preferred_language', ['hi', 'en', 'hinglish', 'auto'])->default('auto');
            $table->unsignedBigInteger('wc_customer_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('cn_channel_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('cn_contacts')->cascadeOnDelete();
            $table->enum('channel', ['whatsapp', 'instagram', 'facebook_lead_ads', 'website']);
            $table->string('provider_account_id', 190)->default('');
            $table->string('external_user_id', 190);
            $table->string('external_phone_id', 190)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('created_at');

            $table->unique(['channel', 'provider_account_id', 'external_user_id'], 'uq_channel_identity');
        });

        Schema::create('cn_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wc_product_id')->nullable();
            $table->unsignedBigInteger('wc_variation_id')->default(0);
            $table->string('sku', 100)->nullable()->index();
            $table->string('product_name', 190);
            $table->boolean('active')->default(true)->index();
            $table->string('facts_version', 64)->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['wc_product_id', 'wc_variation_id'], 'uq_wc_product_variation');
        });

        Schema::create('cn_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('cn_contacts')->cascadeOnDelete();
            $table->enum('source_channel', ['whatsapp', 'instagram', 'facebook_lead_ads', 'website', 'manual', 'other']);
            $table->string('source_external_id', 190)->nullable();
            $table->string('page_id', 190)->nullable();
            $table->string('campaign_id', 190)->nullable();
            $table->string('ad_id', 190)->nullable();
            $table->string('form_id', 190)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 190)->nullable();
            $table->string('utm_content', 190)->nullable();
            $table->string('utm_term', 190)->nullable();
            $table->string('landing_url', 500)->nullable();
            $table->foreignId('product_id')->nullable()->constrained('cn_products')->nullOnDelete();
            $table->unsignedBigInteger('team_id')->default(1);
            $table->enum('status', [
                'new',
                'unassigned',
                'assigned',
                'contacted',
                'qualified',
                'follow_up',
                'converted',
                'lost',
                'archived',
            ])->default('new');
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('qualification_json')->nullable();
            $table->string('loss_reason', 190)->nullable();
            $table->unsignedBigInteger('converted_order_id')->nullable()->index();
            $table->dateTime('first_contacted_at')->nullable();
            $table->dateTime('last_activity_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'owner_user_id'], 'idx_status_owner');
            $table->index(['team_id', 'status'], 'idx_team_status');
            $table->index(['source_channel', 'created_at'], 'idx_source_created');
            $table->index(['source_channel', 'source_external_id'], 'idx_source_ext');
        });

        Schema::create('cn_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('cn_contacts')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('cn_leads')->nullOnDelete();
            $table->enum('channel', ['whatsapp', 'instagram', 'website']);
            $table->string('provider_conversation_id', 190)->nullable();
            $table->enum('status', ['open', 'waiting_customer', 'waiting_team', 'closed'])->default('open');
            $table->enum('control_mode', ['ai_auto', 'ai_draft', 'human', 'paused'])->default('ai_draft');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handover_reason', 190)->nullable();
            $table->dateTime('handover_at')->nullable();
            $table->dateTime('handover_resolved_at')->nullable();
            $table->dateTime('last_inbound_at')->nullable();
            $table->dateTime('last_outbound_at')->nullable();
            $table->dateTime('last_message_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'assigned_user_id'], 'idx_status_assignee');
        });

        Schema::create('cn_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('cn_conversations')->cascadeOnDelete();
            $table->string('provider_message_id', 190)->nullable()->index();
            $table->string('idempotency_key', 190)->unique();
            $table->enum('direction', ['inbound', 'outbound']);
            $table->enum('sender_type', ['customer', 'agent', 'ai', 'system']);
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('ai_run_id')->nullable();
            $table->string('message_type', 40)->default('text');
            $table->string('template_name', 120)->nullable();
            $table->string('policy_decision', 80)->nullable();
            $table->longText('body')->nullable();
            $table->longText('media_metadata_json')->nullable();
            $table->enum('provider_status', ['received', 'queued', 'sent', 'delivered', 'read', 'failed', 'unknown'])->default('received');
            $table->string('failure_code', 100)->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at'], 'idx_conv_created');
            $table->index(['provider_status', 'created_at'], 'idx_status_created');
        });

        Schema::create('cn_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('cn_leads')->cascadeOnDelete();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('note');
            $table->dateTime('created_at');

            $table->index(['lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cn_notes');
        Schema::dropIfExists('cn_messages');
        Schema::dropIfExists('cn_conversations');
        Schema::dropIfExists('cn_leads');
        Schema::dropIfExists('cn_products');
        Schema::dropIfExists('cn_channel_identities');
        Schema::dropIfExists('cn_contacts');
    }
};
