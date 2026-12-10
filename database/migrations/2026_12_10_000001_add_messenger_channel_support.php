<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cn_channel_identities', function (Blueprint $table) {
            $table->enum('channel', ['whatsapp', 'instagram', 'facebook_lead_ads', 'messenger', 'website'])
                ->change();
        });

        Schema::table('cn_leads', function (Blueprint $table) {
            $table->enum('source_channel', [
                'whatsapp',
                'instagram',
                'facebook_lead_ads',
                'messenger',
                'website',
                'manual',
                'other',
            ])->change();
        });

        Schema::table('cn_conversations', function (Blueprint $table) {
            $table->enum('channel', ['whatsapp', 'instagram', 'messenger', 'website'])
                ->change();
        });

        Schema::table('cn_consents', function (Blueprint $table) {
            $table->enum('channel', [
                'whatsapp',
                'instagram',
                'facebook',
                'messenger',
                'email',
                'sms',
                'website',
                'other',
            ])->change();
        });
    }

    public function down(): void
    {
        // Map any messenger-only rows to safe fallback values before shrinking enums on rollback.
        DB::table('cn_channel_identities')->where('channel', 'messenger')->delete();
        DB::table('cn_leads')->where('source_channel', 'messenger')->update(['source_channel' => 'other']);
        DB::table('cn_conversations')->where('channel', 'messenger')->update(['channel' => 'website']);
        DB::table('cn_consents')->where('channel', 'messenger')->update(['channel' => 'facebook']);

        Schema::table('cn_channel_identities', function (Blueprint $table) {
            $table->enum('channel', ['whatsapp', 'instagram', 'facebook_lead_ads', 'website'])
                ->change();
        });

        Schema::table('cn_leads', function (Blueprint $table) {
            $table->enum('source_channel', [
                'whatsapp',
                'instagram',
                'facebook_lead_ads',
                'website',
                'manual',
                'other',
            ])->change();
        });

        Schema::table('cn_conversations', function (Blueprint $table) {
            $table->enum('channel', ['whatsapp', 'instagram', 'website'])
                ->change();
        });

        Schema::table('cn_consents', function (Blueprint $table) {
            $table->enum('channel', [
                'whatsapp',
                'instagram',
                'facebook',
                'email',
                'sms',
                'website',
                'other',
            ])->change();
        });
    }
};
