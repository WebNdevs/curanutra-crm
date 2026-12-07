<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $table = 'cn_conversations';

    protected $fillable = [
        'contact_id',
        'lead_id',
        'channel',
        'provider_conversation_id',
        'status',
        'control_mode',
        'assigned_user_id',
        'handover_reason',
        'handover_at',
        'handover_resolved_at',
        'last_inbound_at',
        'last_outbound_at',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'handover_at' => 'datetime',
            'handover_resolved_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'last_outbound_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id')->orderBy('id');
    }
}
