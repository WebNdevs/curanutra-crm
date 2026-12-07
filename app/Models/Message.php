<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $table = 'cn_messages';

    protected $fillable = [
        'conversation_id',
        'provider_message_id',
        'idempotency_key',
        'direction',
        'sender_type',
        'sender_user_id',
        'ai_run_id',
        'message_type',
        'template_name',
        'policy_decision',
        'body',
        'media_metadata_json',
        'provider_status',
        'failure_code',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
